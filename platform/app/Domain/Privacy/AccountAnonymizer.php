<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Consent\ConsentGrantService;
use App\Domain\Identity\PatientApiTokenService;
use App\Domain\Identity\PatientOtpService;
use App\Enums\AppointmentStatus;
use App\Enums\ConsentStatus;
use App\Models\Appointment;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Izvrsava anonimizaciju naloga (klijent, osoblje ili vlasnik biznisa) po isteku grace perioda.
 *
 * Sta se uklanja: e-mail, telefon, lozinka, API tokeni, sesije, uredjaji, kanali za poruke, aktivne
 * saglasnosti, marketinski pristanci, bilješke o klijentu, ime/datum rodjenja/kontakt u globalnom
 * identitetu, javno ime clana tima, veze ka kalendarima. Sadrzaj koji klijent ili biznis o njemu drzi u slobodnom
 * tekstu se ANONIMIZUJE po pravilu, ne brise: tekst poruka u prepisci se zamjenjuje oznakom (smjer, vrijeme i
 * razgovor ostaju), naslov razgovora se uklanja, komentar recenzije se uklanja a ocjena i odgovor biznisa ostaju
 * (agregati i evidencija biznisa), a podaci u neprihvacenim zahtjevima za prijavu (ime, datum rodjenja, kontakt,
 * upitnik) se uklanjaju. Sta ostaje: termini, racuni i uplate biznisa (poslovni i racunovodstveni zapisi biznisa;
 * rok i granice cuvanja NISU pravno potvrdjeni), te `users` red bez ikakvih licnih podataka jer ga referenciraju
 * append-only audit i istorijski zapisi (Ustav §4). Dokumenti (datoteke) i evidencija obavijesti nisu obuhvaceni.
 *
 * `organization_patient_records`, `client_notes` i sl. su pod FORCE RLS: za svaku organizaciju se otvara
 * transakcija sa PostgreSQL i aplikacionim tenant kontekstom (isti obrazac kao PatientExportService).
 */
final class AccountAnonymizer
{
    /** Oznaka koja zamjenjuje anonimizovan tekst (poruke, naziv u zahtjevu za prijavu). */
    public const string REMOVED_TEXT = '[sadržaj uklonjen]';

    public function __construct(
        private readonly PatientApiTokenService $tokens,
        private readonly PatientOtpService $otp,
        private readonly ConsentGrantService $consents,
        private readonly TenantContext $tenantContext,
        private readonly SetsPostgresTenantVariable $tenantVariable,
    ) {}

    /**
     * @throws AccountDeletionBlockedException
     */
    public function assertCanDelete(User $user): void
    {
        if ($user->is_platform_admin) {
            throw new AccountDeletionBlockedException(AccountDeletionBlockedException::PLATFORM_ADMIN);
        }

        $identity = PatientIdentity::query()->where('user_id', $user->id)->first();

        if ($identity instanceof PatientIdentity && ($count = $this->upcomingForIdentity($identity)) > 0) {
            throw new AccountDeletionBlockedException(AccountDeletionBlockedException::UPCOMING, $count);
        }

        foreach ($this->soleOwnedOrganizationIds($user) as $organizationId) {
            $count = $this->inOrganizationInt($organizationId, fn (): int => Appointment::query()
                ->where('organization_id', $organizationId)
                ->whereIn('status', array_map(static fn (AppointmentStatus $s): string => $s->value, self::upcomingStatuses()))
                ->whereRaw('upper(slot) > now()')
                ->count());

            if ($count > 0) {
                throw new AccountDeletionBlockedException(AccountDeletionBlockedException::UPCOMING, $count);
            }

            $paid = $this->inOrganizationInt($organizationId, fn (): int => DB::table('subscriptions')
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->whereNotNull('provider_reference')
                ->count()) > 0;

            if ($paid) {
                throw new AccountDeletionBlockedException(AccountDeletionBlockedException::SUBSCRIPTION);
            }
        }
    }

    /**
     * Klasifikacija naloga: vlasnik (aktivno `owner_admin` clanstvo), osoblje (bilo koje aktivno clanstvo),
     * klijent. Platform admin se ne brise ovim tokom (null).
     */
    public function kindFor(User $user): ?string
    {
        if ($user->is_platform_admin) {
            return null;
        }

        $memberships = $this->activeMemberships($user);

        if ($memberships === []) {
            return 'client';
        }

        foreach ($memberships as $membership) {
            if ($membership->role === 'owner_admin') {
                return 'owner';
            }
        }

        return 'staff';
    }

    /**
     * @return array<string, int> brojaci za audit (nikad licni podaci)
     */
    public function anonymize(User $user): array
    {
        $counts = ['revoked_consents' => 0, 'removed_channels' => 0, 'closed_organizations' => 0, 'ended_memberships' => 0, 'removed_notes' => 0, 'anonymized_messages' => 0, 'anonymized_reviews' => 0, 'scrubbed_intakes' => 0];

        $this->tokens->revokeAll($user);
        $this->otp->revoke($user);

        $identity = PatientIdentity::query()->where('user_id', $user->id)->first();

        if ($identity instanceof PatientIdentity) {
            $counts = $this->anonymizeIdentity($identity, $counts);
        }

        $soleOwned = $this->soleOwnedOrganizationIds($user);
        $memberships = $this->activeMemberships($user);

        DB::transaction(function () use ($user, $memberships, $soleOwned, &$counts): void {
            $today = CarbonImmutable::now()->toDateString();

            foreach ($memberships as $membership) {
                $this->scrubMemberPersonalData($user, $membership->organization_id);
                $membership->forceFill(['active_until' => $today])->save();
                $counts['ended_memberships']++;
            }

            DB::table('providers')->where('user_id', $user->id)->update([
                'display_name' => 'Bivši član tima',
                'professional_title' => null,
                'accepting_new_patients' => false,
                'profile_status' => 'draft',
            ]);

            foreach ($soleOwned as $organizationId) {
                // Biznis bez ijednog aktivnog vlasnika se zatvara i skida sa javnog imenika; podaci ostaju
                // biznisu (racuni, termini), nista se ne otkazuje tiho jer je provjera blokada prethodila.
                $this->inOrganization($organizationId, static fn (): int => DB::table('locations')->where('organization_id', $organizationId)->update(['public_listed' => false]));
                Organization::query()->whereKey($organizationId)->update(['status' => 'closed']);
                $counts['closed_organizations']++;
            }

            DB::table('staff_devices')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'email' => null,
                'phone' => null,
                'has_email_authentication' => false,
                'mfa_required' => false,
                'mfa_exempt' => false,
                // Nasumican lozinka koja ne odgovara nicemu: prijava je nemoguca.
                'password_hash' => bcrypt(Str::random(64)),
            ])->save();
        });

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private function anonymizeIdentity(PatientIdentity $identity, array $counts): array
    {
        ConsentGrant::query()
            ->where('patient_identity_id', $identity->id)
            ->where('status', ConsentStatus::Active->value)
            ->get()
            ->each(function (ConsentGrant $grant) use (&$counts): void {
                $this->consents->revoke($grant);
                $counts['revoked_consents']++;
            });

        DB::table('channel_opt_in_tokens')->where('patient_identity_id', $identity->id)->delete();

        $removedChannels = PatientChannelIdentity::query()->where('patient_identity_id', $identity->id)->delete();
        $counts['removed_channels'] += is_int($removedChannels) ? $removedChannels : 0;

        foreach (Organization::query()->pluck('id') as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            $counts['removed_notes'] += $this->inOrganizationInt($organizationId, function () use ($organizationId, $identity, &$counts): int {
                $counts = $this->anonymizeFreeText($organizationId, $identity->id, $counts);

                $notes = DB::table('client_notes')
                    ->where('organization_id', $organizationId)
                    ->where('patient_identity_id', $identity->id)
                    ->delete();

                DB::table('marketing_consents')
                    ->where('organization_id', $organizationId)
                    ->where('patient_identity_id', $identity->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => CarbonImmutable::now()]);
                DB::table('client_tag_assignments')->where('organization_id', $organizationId)->where('patient_identity_id', $identity->id)->delete();
                DB::table('waitlist_entries')
                    ->where('organization_id', $organizationId)
                    ->where('patient_identity_id', $identity->id)
                    ->whereIn('status', ['waiting', 'offered'])
                    ->update(['status' => 'cancelled']);
                DB::table('organization_patient_records')
                    ->where('organization_id', $organizationId)
                    ->where('patient_identity_id', $identity->id)
                    ->update([
                        'marketing_opt_in' => false,
                        'marketing_opt_in_at' => null,
                        'alerts_summary' => '[]',
                    ]);

                return $notes;
            });
        }

        $identity->forceFill([
            'user_id' => null,
            'legal_name_enc' => null,
            'date_of_birth_enc' => null,
            'contact_enc' => null,
            'national_id_hash' => null,
        ])->save();

        return $counts;
    }

    /**
     * Anonimizacija slobodnog teksta vezanog za identitet kod JEDNOG biznisa (poziva se u kontekstu biznisa/RLS).
     *
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private function anonymizeFreeText(string $organizationId, string $identityId, array $counts): array
    {
        $placeholder = EncryptedBinary::encrypt(self::REMOVED_TEXT);

        $threadIds = DB::table('message_threads')
            ->where('organization_id', $organizationId)
            ->where('patient_identity_id', $identityId)
            ->pluck('id')
            ->all();

        if ($threadIds !== []) {
            $counts['anonymized_messages'] += DB::table('messages')
                ->where('organization_id', $organizationId)
                ->whereIn('thread_id', $threadIds)
                ->update(['body_enc' => $placeholder]);
            DB::table('message_threads')->whereIn('id', $threadIds)->update(['subject' => null]);
        }

        // Slijepi indeks za spajanje gostiju (rezervacija stolova): anonimizacija prekida vezu kontakt -> identitet.
        DB::table('table_guest_keys')->where('organization_id', $organizationId)->where('patient_identity_id', $identityId)->delete();

        $counts['anonymized_reviews'] += DB::table('reviews')
            ->where('organization_id', $organizationId)
            ->where('patient_identity_id', $identityId)
            ->whereNotNull('comment')
            ->update(['comment' => null]);

        $counts['scrubbed_intakes'] += DB::table('patient_intakes')
            ->where('organization_id', $organizationId)
            ->where('patient_identity_id', $identityId)
            ->update([
                'legal_name_enc' => $placeholder,
                'date_of_birth_enc' => null,
                'contact_enc' => null,
                'questionnaire_enc' => null,
            ]);

        return $counts;
    }

    private function scrubMemberPersonalData(User $user, string $organizationId): void
    {
        $this->inOrganization($organizationId, function () use ($user, $organizationId): void {
            DB::table('practice_team_members')
                ->where('organization_id', $organizationId)
                ->where('user_id', $user->id)
                ->update(['display_name' => 'Bivši član tima', 'title' => null, 'short_bio' => null, 'public' => false, 'user_id' => null]);

            $providerId = DB::table('providers')->where('user_id', $user->id)->value('id');

            if (is_string($providerId)) {
                DB::table('calendar_connections')->where('organization_id', $organizationId)->where('provider_id', $providerId)->delete();
                DB::table('calendar_feed_tokens')
                    ->where('organization_id', $organizationId)
                    ->where('provider_id', $providerId)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => CarbonImmutable::now()]);
            }
        });
    }

    /**
     * Organizacije u kojima je korisnik JEDINI aktivni vlasnik.
     *
     * @return list<string>
     */
    private function soleOwnedOrganizationIds(User $user): array
    {
        $today = CarbonImmutable::now()->toDateString();
        $ids = [];

        foreach ($this->activeMemberships($user) as $membership) {
            if ($membership->role !== 'owner_admin') {
                continue;
            }

            // Tudja clanstva istog biznisa se vide samo u kontekstu tog biznisa (RLS `tenant_isolation`).
            $others = $this->inOrganization($membership->organization_id, static fn (): bool => OrganizationMembership::query()
                ->where('organization_id', $membership->organization_id)
                ->where('role', 'owner_admin')
                ->where('user_id', '!=', $user->id)
                ->where('active_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
                ->exists());

            if (! $others) {
                $ids[] = $membership->organization_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<OrganizationMembership>
     */
    private function activeMemberships(User $user): array
    {
        $today = CarbonImmutable::now()->toDateString();

        // Vlastita clanstva korisnika (RLS `user_own_read`, termini.user_id), bez konteksta biznisa.
        return array_values(CrossTenantAccess::forUser($user->id, static fn (): array => OrganizationMembership::query()
            ->where('user_id', $user->id)
            ->where('active_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
            ->get()
            ->all()));
    }

    /** Broji nadolazece termine klijenta kroz SVE biznise (po biznisu u RLS kontekstu). */
    public function upcomingForIdentity(PatientIdentity $identity): int
    {
        $total = 0;

        foreach (Organization::query()->pluck('id') as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            $total += $this->inOrganizationInt($organizationId, fn (): int => Appointment::query()
                ->where('organization_id', $organizationId)
                ->where('patient_identity_id', $identity->id)
                ->whereIn('status', array_map(static fn (AppointmentStatus $s): string => $s->value, self::upcomingStatuses()))
                ->whereRaw('upper(slot) > now()')
                ->count());
        }

        return $total;
    }

    /** @return list<AppointmentStatus> */
    private static function upcomingStatuses(): array
    {
        return [AppointmentStatus::Requested, AppointmentStatus::Held, AppointmentStatus::Confirmed];
    }

    /**
     * @param  Closure(): int  $callback
     */
    private function inOrganizationInt(string $organizationId, Closure $callback): int
    {
        return $this->inOrganization($organizationId, $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inOrganization(string $organizationId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($organizationId, $callback): mixed {
            $this->tenantVariable->set($organizationId);

            return $this->tenantContext->runFor($organizationId, $callback);
        });
    }
}

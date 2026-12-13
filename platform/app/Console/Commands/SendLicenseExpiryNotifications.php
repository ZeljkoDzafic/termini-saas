<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\LicenseStatus;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use App\Enums\NotificationChannel;
use App\Events\LicenseExpiringSoon;
use App\Models\NotificationLog;
use App\Models\ProviderEngagement;
use App\Models\ProviderLicense;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * T110 / FR-014 / DENTIST-PROFILES.md "Licenca": obavjestenje o skorom isteku licence se
 * generise PRIJE `expires_on` — komanda nalazi licence ciji istek pada unutar
 * config('licenses.expiry_notification_window_days') prozora i za svaku organizaciju u kojoj
 * pruzalac ima aktivan angazman upisuje red u `notification_log`.
 *
 * U red idu ISKLJUCIVO metapodaci — kanal, template_key, status i interna referenca licence —
 * NIKAD sadrzaj poruke (AGENTS.md pravilo 7, T1204). Stvarni SMS/email provajder jos ne postoji
 * (T306/T1204), pa je upis metapodataka + LicenseExpiringSoon event cijeli posao ove komande;
 * buduci dispatcher slusa event i salje stvarnu poruku.
 *
 * Deduplikacija: `notification_log` nema kolonu za licencu (migracija 0001_01_01_000010, nova
 * migracija je van dosega T110), pa se kao interna referenca za idempotentnost koristi
 * `provider_message_id` u obliku "license:{uuid}:{expires_on}" — sadrzi samo UUID i ISO datum,
 * nikakav slobodan tekst. Ponovljeni dnevni poziv unutar istog prozora NE duplira zapis; promjena
 * `expires_on` (obnova licence) ponovo naoruzava upozorenje jer mijenja referencu. Kad stvarna
 * integracija (T306/T1204) bude preuzimala ove redove, mora sacuvati referencu ili dobiti
 * vlastitu kolonu.
 *
 * Idempotentna po pozivu, bezbjedna za dnevno pokretanje. Registracija u scheduler ide u
 * routes/console.php (van dosega ovog taska):
 * Schedule::command('licenses:notify-expiring')->dailyAt('06:00').
 */
final class SendLicenseExpiryNotifications extends Command
{
    private const string TEMPLATE_KEY = 'license_expiry_warning';

    protected $signature = 'licenses:notify-expiring';

    protected $description = 'Evidentira obavjestenja o skorom isteku licenci pruzalaca u notification_log — samo metapodaci, nikad sadrzaj poruke.';

    public function handle(): int
    {
        // config() vraca mixed po Laravel-ovom stubu; tip garantuje config/licenses.php (env()
        // cast na int tamo) — isti @var obrazac kao AppointmentReminderService::sendDueReminders().
        /** @var int $windowDays */
        $windowDays = config('licenses.expiry_notification_window_days', 30);

        $today = CarbonImmutable::now()->startOfDay();
        $written = 0;

        foreach ($this->expiringLicenses($today, $windowDays) as $license) {
            if ($license->expires_on === null) {
                continue; // whereNotNull vec garantuje, ali PHPStan-u treba dokaz.
            }

            $expiresOn = $license->expires_on->toDateString();
            $reference = sprintf('license:%s:%s', $license->id, $expiresOn);

            foreach ($this->organizationIdsFor($license->provider_id, $today) as $organizationId) {
                // `notification_log` je pod RLS-om: dedup upit i upis idu u kontekstu biznisa.
                $written += RunsInTenant::run(
                    $organizationId,
                    fn (): int => $this->notifyOnce($license->id, $expiresOn, $organizationId, $reference),
                );
            }
        }

        $this->info(sprintf('Upisano %d obavjestenja o skorom isteku licence u notification_log.', $written));

        return self::SUCCESS;
    }

    /**
     * Licence ciji `expires_on` pada u [danas, danas + prozor]. Terminalni statusi se preskacu:
     * 'expired'/'suspended' vec blokiraju javni booking (LicenseBookingGuard) pa "skori istek"
     * za njih nema smisla, a 'rejected' licenca nikad nije ni vazila. 'pending' se ukljucuje —
     * licenca u verifikaciji sa bliskim istekom je i dalje signal koji ordinacija treba cuti.
     *
     * @return list<ProviderLicense>
     */
    private function expiringLicenses(CarbonImmutable $today, int $windowDays): array
    {
        // array_values(), ne Collection::values()->all(): Larastan-ov stub za all() vraca
        // array<TKey, TValue>, sto PHPStan level max ne prihvata kao list<T> — array_values je
        // jedini oblik koji stvarno suzava tip.
        return array_values(
            ProviderLicense::query()
                ->whereNotNull('expires_on')
                ->where('expires_on', '>=', $today->toDateString())
                ->where('expires_on', '<=', $today->addDays($windowDays)->toDateString())
                ->whereNotIn('status', [LicenseStatus::Expired, LicenseStatus::Suspended, LicenseStatus::Rejected])
                ->get()
                ->all()
        );
    }

    /**
     * Organizacije u kojima pruzalac danas ima aktivan angazman — one su primaoci obavjestenja
     * (notification_log.organization_id je NOT NULL; licenca je globalna, ali obavjestenje se
     * vodi po tenantu). withoutTenantScope je opravdan: komanda radi preko SVIH tenanata, isti
     * obrazac kao PublicProfilePublisher::locationHasActiveLicense().
     *
     * @return list<string>
     */
    private function organizationIdsFor(string $providerId, CarbonImmutable $today): array
    {
        // `provider_engagements` je pod RLS-om: komanda radi preko SVIH biznisa pa ih trazi kao platforma (sistemski kontekst), a upis ide po biznisu.
        return array_values(
            CrossTenantAccess::asPlatformAdmin(static fn (): array => ProviderEngagement::withoutTenantScope()
                ->where('provider_id', $providerId)
                ->where('starts_on', '<=', $today->toDateString())
                ->where(function ($query) use ($today): void {
                    $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today->toDateString());
                })
                ->get()
                ->map(static fn (ProviderEngagement $engagement): string => $engagement->organization_id)
                ->unique()
                ->all())
        );
    }

    /**
     * Upise jedan notification_log red za (licenca, organizacija) ako vec ne postoji; vraca broj
     * upisanih redova (0 ili 1). TenantContext je postavljen od pozivaoca, pa BelongsToTenant
     * scope na NotificationLog vazi i za dedup upit i za insert.
     */
    private function notifyOnce(string $licenseId, string $expiresOn, string $organizationId, string $reference): int
    {
        $alreadyNotified = NotificationLog::query()
            ->where('template_key', self::TEMPLATE_KEY)
            ->where('provider_message_id', $reference)
            ->exists();

        if ($alreadyNotified) {
            return 0;
        }

        NotificationLog::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => null,
            'channel' => NotificationChannel::Email,
            'template_key' => self::TEMPLATE_KEY,
            'status' => 'queued',
            'provider_message_id' => $reference,
        ]);

        event(new LicenseExpiringSoon($licenseId, $organizationId, $expiresOn));

        return 1;
    }
}

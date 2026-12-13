<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Enums\AppointmentStatus;
use App\Enums\LicenseStatus;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Review;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;

/**
 * Signali povjerenja dozvoljeni u marketplaceu (DENTIST-PROFILES.md "Povjerenje i ranking"):
 * verifikovan identitet, verifikovana aktivna licenca, verifikovana specijalnost, godine
 * iskustva, broj zavrsenih termina, ocjena i broj verifikovanih recenzija, prosjecno vrijeme
 * potvrde termina, dostupnost za nove pacijente.
 *
 * "Ranking ne smije favorizovati stomatologa zato sto ima pristup vecoj kolicini zdravstvenih
 * podataka" — zato ova klasa NAMJERNO vraca samo AGREGATNE brojeve (broj termina, prosjek
 * ocjene), nikad sam obim/sadrzaj klinickog rada niti listu pacijenata.
 *
 * `average_confirmation_time_minutes` ostaje null u MVP-u — mjerenje vremena potvrde termina
 * zavisi od dogadjaja koje jos ne emituje Scheduling domen (van naseg opsega); polje je ovdje
 * da prezentacioni sloj vec ima stabilan ugovor kad ta metrika bude dostupna.
 */
final readonly class TrustSignalsService
{
    /**
     * @return array{
     *     verified_identity: bool,
     *     verified_active_license: bool,
     *     specialties: list<string>,
     *     years_experience: int|null,
     *     completed_appointments_count: int,
     *     rating_average: float,
     *     reviews_count: int,
     *     average_confirmation_time_minutes: null,
     *     accepting_new_patients: bool,
     * }
     */
    public function forProvider(Provider $provider): array
    {
        // Osoblje nema vlastiti `organization_id` (moze raditi u vise biznisa), a `appointments` su pod RLS-om biznisa:
        // organizacije se nalaze preko angazmana (`provider_engagements` je pod RLS-om: lookup ide kao platforma, sistemski kontekst), pa se brojanje i agregat
        // ocjena rade po biznisu u njegovom kontekstu (produkcijska rola bez konteksta vidi 0 redova).
        $organizationIds = CrossTenantAccess::asPlatformAdmin(static fn (): array => ProviderEngagement::withoutTenantScope()
            ->where('provider_id', $provider->id)
            ->distinct()
            ->pluck('organization_id')
            ->filter(static fn (mixed $id): bool => is_string($id))
            ->values()
            ->all());

        $completedAppointmentsCount = 0;
        $ratingSum = 0.0;
        $reviewsCount = 0;

        foreach ($organizationIds as $organizationId) {
            $organizationId = (string) $organizationId;
            $count = RunsInTenant::run($organizationId, static fn (): int => Appointment::withoutTenantScope()
                ->where('organization_id', $organizationId)
                ->where('provider_id', $provider->id)
                ->where('status', AppointmentStatus::Completed)
                ->count());
            $completedAppointmentsCount += $count;

            // Review::first() vraca hidriran Review sa dinamickim atributima iz selectRaw() agregata.
            /** @var object{rating_sum: string|null, reviews_count: int}|null $stats */
            $stats = RunsInTenant::run($organizationId, static fn (): mixed => Review::withoutTenantScope()
                ->join('appointments', 'appointments.id', '=', 'reviews.appointment_id')
                ->where('appointments.organization_id', $organizationId)
                ->where('appointments.provider_id', $provider->id)
                ->where('reviews.status', 'published')
                ->selectRaw('SUM(reviews.rating) AS rating_sum, COUNT(*) AS reviews_count')
                ->first());

            if ($stats !== null) {
                $ratingSum += (float) ($stats->rating_sum ?? 0);
                $reviewsCount += $stats->reviews_count;
            }
        }

        return [
            // $provider->profile je stvarno nullable (HasOne, providerprofile moze ne postojati)
            // — PHPStan-ov "nullsafe.neverNull" ovdje je lazno pozitivan poznati obrazac za
            // `?->x ?? default` (fires bez obzira na stvarnu nullability lijeve strane, vidi
            // isti obrazac u SearchIndexer::toIndexEntry() i PublicProfileService::presentProvider()).
            // @phpstan-ignore-next-line nullsafe.neverNull
            'verified_identity' => $provider->profile?->verified_identity ?? false,
            'verified_active_license' => $this->hasVerifiedActiveLicense($provider),
            'specialties' => $provider->specialties,
            'years_experience' => $provider->years_experience,
            'completed_appointments_count' => $completedAppointmentsCount,
            'rating_average' => $reviewsCount > 0 ? round($ratingSum / $reviewsCount, 2) : 0.0,
            'reviews_count' => $reviewsCount,
            'average_confirmation_time_minutes' => null,
            'accepting_new_patients' => $provider->accepting_new_patients,
        ];
    }

    private function hasVerifiedActiveLicense(Provider $provider): bool
    {
        $today = now()->toDateString();

        return $provider->licenses()
            ->where('status', LicenseStatus::Verified)
            ->where(function ($query) use ($today): void {
                $query->whereNull('expires_on')->orWhere('expires_on', '>=', $today);
            })
            ->exists();
    }
}

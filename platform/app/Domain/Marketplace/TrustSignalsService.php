<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Enums\AppointmentStatus;
use App\Enums\LicenseStatus;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\Review;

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
        $completedAppointmentsCount = Appointment::withoutTenantScope()
            ->where('provider_id', $provider->id)
            ->where('status', AppointmentStatus::Completed)
            ->count();

        // Review::first() ovdje vraca hidriran Review model, ali sa dinamickim atributima
        // (rating_avg/reviews_count) koji ne postoje kao stvarne kolone reviews tabele — dolaze
        // iz selectRaw() agregata, pa PHPStan ne moze znati njihov tip iz modelskog docblocka.
        /** @var object{rating_avg: string|null, reviews_count: int}|null $reviewStats */
        $reviewStats = Review::withoutTenantScope()
            ->join('appointments', 'appointments.id', '=', 'reviews.appointment_id')
            ->where('appointments.provider_id', $provider->id)
            ->where('reviews.status', 'published')
            ->selectRaw('AVG(reviews.rating) AS rating_avg, COUNT(*) AS reviews_count')
            ->first();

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
            'rating_average' => $reviewStats !== null && $reviewStats->rating_avg !== null
                ? round((float) $reviewStats->rating_avg, 2)
                : 0.0,
            'reviews_count' => $reviewStats !== null ? (int) $reviewStats->reviews_count : 0,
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

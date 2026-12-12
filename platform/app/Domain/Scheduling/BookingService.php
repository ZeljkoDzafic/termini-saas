<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\PhasePlan;
use App\Domain\Availability\ProviderAvailabilityResolver;
use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Domain\Billing\Packages\PackageReservations;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentConfirmed;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * T303/T304: potvrdjuje termin uz stvarnu rezervaciju svih obaveznih resursa u jednoj transakciji
 * — Ustav §5 "Sistem ne smije potvrditi termin ako bilo koji obavezni resurs nije dostupan."
 *
 * Odbrana u dva sloja (ARCHITECTURE.md "Zakazivanje" — "Exclusion constraint je posljednja
 * zastita od kolizije"):
 *
 *   1. Aplikaciona ponovna provjera UNUTAR transakcije (korak 7 booking algoritma) — ProviderAvailabilityResolver
 *      i ResourceAvailabilityResolver se pozivaju OPET, ne se oslanja na rezultat SlotFinder-a
 *      koji je mozda zastario izmedju prikaza slota i potvrde.
 *   2. `EXCLUDE USING gist` na `provider_busy_intervals`/`appointment_resources` (SQLSTATE 23P01)
 *      hvata slucaj kad dva zahtjeva prodju provjeru #1 ISTOVREMENO (obje transakcije citaju
 *      "slobodno" prije nego ijedna upise) — jedina situacija koju cist aplikacioni presjek ne
 *      moze sam sprijeciti bez DB-nivo garancije.
 *
 * NAMJERNO ne koristi SERIALIZABLE izolaciju: pod SERIALIZABLE bi PostgreSQL mogao odbiti drugu
 * transakciju sa generickim "could not serialize access" (SQLSTATE 40001) prije nego uopste
 * stigne do INSERT-a koji bi trigerovao exclusion constraint, cineci ishod nedeterministickim
 * izmedju 40001 i 23P01. Default READ COMMITTED + eksplicitan catch SQLSTATE 23P01 daje
 * deterministicno, testabilno ponasanje: kad dvije transakcije zaista trkaju za isti resurs,
 * druga UVIJEK dobija exclusion_violation (index-nivo provjera se ne odgadja do commita), sto
 * ovaj servis pretvara u SlotNoLongerAvailableException.
 */
final class BookingService
{
    public function __construct(
        private readonly AvailabilityEngine $engine,
        private readonly ProviderAvailabilityResolver $providerAvailability,
        private readonly ResourceAvailabilityResolver $resourceAvailability,
        private readonly LicenseBookingGuard $licenseGuard,
        private readonly PackageReservations $packages,
    ) {}

    /**
     * DIRECT booking (services.booking_mode = 'direct'): kreira i odmah potvrdjuje termin.
     */
    public function confirm(
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $patientIdentityId,
        string $source = 'staff',
        ?string $seriesId = null,
        bool $quiet = false,
    ): Appointment {
        return $this->confirmAppointment(null, $service, $location, $engagement, $start, $end, $patientIdentityId, $source, $seriesId, $quiet);
    }

    /**
     * INDIRECT booking (ADR-0005): potvrdjuje vec postojeci 'requested' termin nakon sto osoblje
     * odabere tacnu uslugu/pruzaoca/trajanje — koristi ga IndirectBookingService::confirm().
     */
    public function confirmRequested(
        Appointment $appointment,
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): Appointment {
        if ($appointment->status !== AppointmentStatus::Requested && $appointment->status !== AppointmentStatus::Held) {
            throw new RuntimeException(sprintf(
                'Samo "requested" ili "held" termin moze biti potvrdjen (appointment %s ima status %s).',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        return $this->confirmAppointment($appointment, $service, $location, $engagement, $start, $end, $appointment->patient_identity_id, $appointment->source);
    }

    private function confirmAppointment(
        ?Appointment $appointment,
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $patientIdentityId,
        string $source,
        ?string $seriesId = null,
        bool $quiet = false,
    ): Appointment {
        // T110: istekla/suspendovana licenca zaustavlja NOVI JAVNI booking (spec.md US-02A) —
        // vazi za oba javna puta (direktan confirm() sa javnim izvorom i indirektan
        // confirmRequested(), gdje $source dolazi iz appointment.source). Provjera je namjerno
        // PRIJE transakcije: ne mijenja postojecu transakcionu/exclusion logiku (Ustav §5),
        // samo odbija javni zahtjev prije nego ista bude upisano. Interno 'staff' zakazivanje
        // NIJE blokirano (vidi LicenseBookingGuard).
        if ($this->licenseGuard->isPublicSource($source)) {
            $this->licenseGuard->ensureProviderMayAcceptPublicBooking($engagement->provider_id);
        }

        // buffer_before_min/buffer_after_min DB default je 0, ali Eloquent::create() ne osvjezava
        // model tim defaultom u memoriji — ?? 0 pokriva Service kreiran bez eksplicitnih vrijednosti.
        $blockedWindow = $this->engine->blockedWindowFor($start, $end, $service->buffer_before_min ?? 0, $service->buffer_after_min ?? 0);

        return DB::transaction(function () use ($appointment, $service, $location, $engagement, $start, $end, $patientIdentityId, $source, $blockedWindow, $seriesId, $quiet): Appointment {
            // Korak 7: ponovna provjera unutar transakcije — nikad se ne vjeruje slotu koji je
            // izracunat prije otvaranja transakcije. Usluga sa fazama (T-0001 korak 3) trazi osoblje samo u aktivnim.
            $providerWindows = PhasePlan::providerWindowsFor($service, $start, $end, $service->buffer_before_min ?? 0, $service->buffer_after_min ?? 0);

            foreach ($providerWindows as $window) {
                if (! $this->providerAvailability->isAvailable($engagement, $location, $window->start ?? $start, $window->end ?? $end)) {
                    throw new SlotNoLongerAvailableException('Pruzalac vise nije dostupan u trazenom terminu.');
                }
            }

            $reservedResources = ResourceReserver::pick($this->resourceAvailability, $service, $location, $blockedWindow->start ?? $start, $blockedWindow->end ?? $end);

            try {
                if ($appointment === null) {
                    $appointment = Appointment::create([
                        'organization_id' => $location->organization_id,
                        'location_id' => $location->id,
                        'patient_identity_id' => $patientIdentityId,
                        'provider_id' => $engagement->provider_id,
                        'service_id' => $service->id,
                        'service_variant_id' => EffectiveService::variantIdOf($service),
                        'slot' => new TimeRange($start, $end),
                        'status' => AppointmentStatus::Confirmed,
                        'source' => $source,
                        'series_id' => $seriesId,
                    ]);
                } else {
                    $appointment->provider_id = $engagement->provider_id;
                    $appointment->service_id = $service->id;
                    $appointment->service_variant_id = EffectiveService::variantIdOf($service) ?? $appointment->service_variant_id;
                    $appointment->slot = new TimeRange($start, $end);
                    $appointment->status = AppointmentStatus::Confirmed;
                    $appointment->save();
                }

                foreach ($providerWindows as $window) {
                    ProviderBusyInterval::create([
                        'provider_id' => $engagement->provider_id,
                        'appointment_id' => $appointment->id,
                        'slot' => $window,
                        'active' => true,
                    ]);
                }

                foreach ($reservedResources as $resource) {
                    AppointmentResource::create([
                        'appointment_id' => $appointment->id,
                        'resource_id' => $resource->id,
                        'slot' => $blockedWindow,
                        'active' => true,
                    ]);
                }
            } catch (QueryException $e) {
                if ($this->isExclusionViolation($e)) {
                    throw new SlotNoLongerAvailableException(previous: $e);
                }

                throw $e;
            }

            // Klijent sa aktivnim paketom za ovu uslugu: termin se rezervise iz paketa (spec 004 X19).
            $this->packages->reserveFor($appointment);

            event(new AppointmentConfirmed((string) $appointment->id, $appointment->organization_id, $quiet));

            return $appointment;
        });
    }

    /**
     * PostgreSQL SQLSTATE 23P01 = exclusion_violation — jedini kod koji ovaj servis pretvara u
     * domensku SlotNoLongerAvailableException; sve ostale greske se prosljedjuju nepromijenjene
     * jer ne predstavljaju "slot vise nije dostupan" nego stvarni bug/infrastrukturni problem.
     */
    private function isExclusionViolation(QueryException $e): bool
    {
        if (in_array($e->getCode(), ['23P01', '40P01'], true)) {
            return true;
        }

        $errorInfo = $e->errorInfo ?? null;

        return is_array($errorInfo) && in_array($errorInfo[0] ?? null, ['23P01', '40P01'], true);
    }
}

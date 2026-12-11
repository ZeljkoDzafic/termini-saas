<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRequested;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * T304 / ADR-0005: javni booking je podrazumijevano INDIRECT — kreira zahtjev ('requested') koji
 * ceka eksplicitnu potvrdu ordinacije prije nego postane 'confirmed'; NE rezervise nijedan resurs
 * dok se ne potvrdi (za razliku od HoldService, koji rezervise privremeno za DIRECT tok).
 */
final class IndirectBookingService
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly LicenseBookingGuard $licenseGuard,
    ) {}

    /**
     * Pacijent salje INDIRECT zahtjev — ne zna jos tacnu uslugu/trajanje/pruzaoca, zato provider
     * moze biti null (osoblje ga bira pri potvrdi).
     */
    public function request(
        Service $service,
        Location $location,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $patientIdentityId,
        ?Provider $provider = null,
        string $source = 'patient_portal',
    ): Appointment {
        // T110: kad pacijent trazi KONKRETNOG pruzaoca, expired/suspended licenca odbija javni
        // zahtjev odmah (rana povratna informacija pacijentu). Kad je provider null, provjera
        // pada na potvrdu — BookingService::confirmRequested() je obavezna tacka blokade jer se
        // tek tamo zna pruzalac (i tamo se NOVI javni termin stvarno potvrdjuje).
        if ($provider !== null && $this->licenseGuard->isPublicSource($source)) {
            $this->licenseGuard->ensureProviderMayAcceptPublicBooking($provider->id);
        }

        $appointment = Appointment::create([
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'patient_identity_id' => $patientIdentityId,
            'provider_id' => $provider?->id,
            'service_id' => $service->id,
            'service_variant_id' => EffectiveService::variantIdOf($service),
            'slot' => new TimeRange($start, $end),
            'status' => AppointmentStatus::Requested,
            'source' => $source,
        ]);

        event(new AppointmentRequested((string) $appointment->id));

        return $appointment;
    }

    /**
     * Osoblje potvrdjuje zahtjev nakon sto odabere tacnu uslugu/pruzaoca/trajanje — ovdje se
     * PRVI PUT rezervisu resursi (BookingService::confirmRequested(), korak 7 booking algoritma).
     */
    public function confirm(
        Appointment $appointment,
        Service $service,
        Location $location,
        ProviderEngagement $engagement,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): Appointment {
        if ($appointment->status !== AppointmentStatus::Requested) {
            throw new RuntimeException(sprintf(
                'Samo "requested" zahtjev moze biti potvrdjen (appointment %s ima status %s).',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        return $this->bookingService->confirmRequested($appointment, $service, $location, $engagement, $start, $end);
    }

    /**
     * Odbijen ili istekao zahtjev ne rezervise nijedan resurs (T304 acceptance) jer ga
     * IndirectBookingService::request() nikad nije ni rezervisao — ovdje samo mijenjamo status.
     */
    public function reject(Appointment $appointment, string $reason = 'staff_rejected'): void
    {
        if ($appointment->status !== AppointmentStatus::Requested) {
            throw new RuntimeException(sprintf(
                'Samo "requested" zahtjev moze biti odbijen (appointment %s ima status %s).',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        $appointment->status = AppointmentStatus::Cancelled;
        $appointment->save();

        event(new AppointmentCancelled((string) $appointment->id, $reason));
    }
}

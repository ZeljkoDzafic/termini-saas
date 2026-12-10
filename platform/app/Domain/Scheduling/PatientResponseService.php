<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Service;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Routing\UrlGenerator;

/**
 * Odgovor pacijenta na podsjetnik (spec 002 PX-14): potvrda dolaska ili otkaz, linkom bez prijave.
 *
 * Link je potpisan i istice u trenutku pocetka termina. U potpis ulaze i ordinacija i termin:
 * `appointments` ima FORCE ROW LEVEL SECURITY, pa kontroler mora znati ordinaciju PRIJE citanja
 * termina, a potpis garantuje da par nije izmijenjen. Stranica ne prikazuje ime pacijenta ni uslugu
 * (link moze vidjeti bilo ko sa telefonom u ruci).
 */
final class PatientResponseService
{
    public function __construct(
        private readonly CancellationService $cancellations,
        private readonly AuditLogger $audit,
        private readonly UrlGenerator $urls,
        private readonly RescheduleService $rescheduling,
        private readonly SlotDiscoveryService $slots,
    ) {}

    /** Koliko dana unaprijed se nude slotovi za pomjeranje. */
    private const int RESCHEDULE_DAYS_AHEAD = 14;

    public function link(Appointment $appointment): ?string
    {
        $start = $appointment->slot->start;

        if ($start === null || $start->isPast()) {
            return null;
        }

        return $this->urls->temporarySignedRoute('appointment.respond', $start, [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);
    }

    public static function canRespond(Appointment $appointment): bool
    {
        $start = $appointment->slot->start;

        return in_array($appointment->status, [AppointmentStatus::Confirmed, AppointmentStatus::Held], true)
            && $start !== null
            && $start->isFuture();
    }

    /**
     * Link ne smije otkazati termin prije isteka roka lokacije (isto pravilo kao portal klijenta)
     * niti kad je biznis iskljucio samostalni otkaz.
     */
    public static function canCancel(Appointment $appointment): bool
    {
        return self::canRespond($appointment) && PatientPortalAppointments::canCancel($appointment);
    }

    /**
     * Samostalno pomjeranje: samo potvrdjen termin, ukljuceno na lokaciji, do roka
     * `patient_reschedule_notice_hours` i dok klijent nije potrosio `patient_max_reschedules`.
     */
    public static function canReschedule(Appointment $appointment): bool
    {
        $location = $appointment->location;
        $start = $appointment->slot->start;

        if (! $location instanceof Location || $start === null || $appointment->status !== AppointmentStatus::Confirmed) {
            return false;
        }

        return $location->patient_self_reschedule
            && $appointment->reschedule_count < $location->patient_max_reschedules
            && CarbonImmutable::instance($start)->subHours($location->patient_reschedule_notice_hours)->isFuture();
    }

    public function rescheduleLink(Appointment $appointment): ?string
    {
        $start = $appointment->slot->start;

        if ($start === null || ! self::canReschedule($appointment)) {
            return null;
        }

        return $this->urls->temporarySignedRoute('appointment.reschedule', $start, [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);
    }

    /**
     * Slobodni javni slotovi za isto osoblje i uslugu, grupisani po lokalnom danu lokacije
     * (ista javna projekcija kao online zakazivanje: najava, horizont i limiti po danu vaze).
     *
     * @return array<string, list<array{starts_at: string, label: string}>>
     */
    public function rescheduleOptions(Appointment $appointment): array
    {
        $location = $appointment->location;
        $service = $appointment->service_id !== null ? Service::query()->find($appointment->service_id) : null;

        if (! $location instanceof Location || ! $service instanceof Service || ! self::canReschedule($appointment)) {
            return [];
        }

        $from = CarbonImmutable::now();
        $found = $this->slots->publicFreeSlots($location, $service, $from, $from->addDays(self::RESCHEDULE_DAYS_AHEAD));
        $options = [];

        foreach ($found as $slot) {
            if ($appointment->provider_id !== null && $slot['provider_id'] !== $appointment->provider_id) {
                continue;
            }

            $start = CarbonImmutable::parse($slot['starts_at'])->setTimezone($location->timezone);
            $options[$start->toDateString()][] = ['starts_at' => $start->toIso8601String(), 'label' => $start->format('H:i')];
        }

        return $options;
    }

    /**
     * @throws AppointmentCannotBeRescheduledException
     * @throws SlotNoLongerAvailableException
     */
    public function reschedule(Appointment $appointment, CarbonImmutable $newStart): void
    {
        if (! self::canReschedule($appointment)) {
            throw new AppointmentCannotBeRescheduledException('Pomjeranje preko linka nije dozvoljeno za ovaj termin.');
        }

        $offered = false;

        foreach ($this->rescheduleOptions($appointment) as $day) {
            foreach ($day as $option) {
                $offered = $offered || CarbonImmutable::parse($option['starts_at'])->equalTo($newStart);
            }
        }

        if (! $offered) {
            throw new SlotNoLongerAvailableException('Termin više nije javno slobodan.');
        }

        $from = $appointment->slot->start;
        $this->rescheduling->reschedule($appointment, $newStart);
        $appointment->reschedule_count++;
        $appointment->save();

        $this->record($appointment, 'appointment.patient_rescheduled', ['from' => $from?->toIso8601String(), 'to' => $newStart->toIso8601String()]);
    }

    public function confirm(Appointment $appointment): void
    {
        if (! self::canRespond($appointment) || $appointment->patient_confirmed_at !== null) {
            return;
        }

        $appointment->patient_confirmed_at = CarbonImmutable::now();
        $appointment->save();

        $this->record($appointment, 'appointment.patient_confirmed');
    }

    public function cancel(Appointment $appointment): void
    {
        if (! self::canCancel($appointment)) {
            return;
        }

        $this->cancellations->cancel($appointment, 'patient_link', offerToWaitlist: true);
        $this->record($appointment, 'appointment.patient_cancelled');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(Appointment $appointment, string $action, array $context = []): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $appointment->patient_identity_id,
            purpose: 'patient_self_service',
            consentGrantId: null,
            result: 'success',
            context: ['channel' => 'reminder_link', ...$context],
            actorUserId: null,
            actingOrganizationId: $appointment->organization_id,
        ));
        $this->audit->flush();
    }
}

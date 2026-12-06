<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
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
    ) {}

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
        if (! self::canRespond($appointment)) {
            return;
        }

        $this->cancellations->cancel($appointment, 'patient_link', offerToWaitlist: true);
        $this->record($appointment, 'appointment.patient_cancelled');
    }

    private function record(Appointment $appointment, string $action): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $appointment->patient_identity_id,
            purpose: 'patient_self_service',
            consentGrantId: null,
            result: 'success',
            context: ['channel' => 'reminder_link'],
            actorUserId: null,
            actingOrganizationId: $appointment->organization_id,
        ));
        $this->audit->flush();
    }
}

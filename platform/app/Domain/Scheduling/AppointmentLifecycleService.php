<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentCompleted;
use App\Models\Appointment;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Tok prijema na dan termina: potvrdjen -> pacijent stigao -> u toku -> zavrsen.
 *
 * Otkazivanje, no-show i potvrda zahtjeva NISU ovdje — oni oslobadjaju ili rezervisu resurse i
 * imaju vlastite servise (CancellationService, NoShowService, IndirectBookingService). Ovi
 * prelazi resurse ne diraju: rezervacija stolice i pruzaoca ostaje aktivna do kraja termina.
 *
 * Audit: svaki prelaz upisuje `appointment.status_changed` sa SAMO starim i novim statusom.
 * Namjerno ne ChangeAuditObserver nad Appointment modelom: on bi u kontekst upisao sve atribute,
 * ukljucujuci `triage_summary` (opis simptoma), sto pravilo 7 iz AGENTS.md zabranjuje.
 */
final class AppointmentLifecycleService
{
    /**
     * @var array<string, list<AppointmentStatus>>
     */
    private const array ALLOWED = [
        'confirmed' => [AppointmentStatus::CheckedIn, AppointmentStatus::InProgress],
        'checked_in' => [AppointmentStatus::InProgress, AppointmentStatus::Completed],
        'in_progress' => [AppointmentStatus::Completed],
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CurrentUserContext $currentUser,
        private readonly TenantContext $tenantContext,
    ) {}

    public function checkIn(Appointment $appointment): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::CheckedIn);
    }

    public function start(Appointment $appointment): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::InProgress);
    }

    public function complete(Appointment $appointment): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::Completed);
    }

    public static function canTransition(Appointment $appointment, AppointmentStatus $to): bool
    {
        return in_array($to, self::ALLOWED[$appointment->status->value] ?? [], true);
    }

    private function transition(Appointment $appointment, AppointmentStatus $to): Appointment
    {
        // Provjera ide nad ZAKLJUCANIM redom iz baze, ne nad stanjem u memoriji: otkazivanje koje
        // se upise izmedju ucitavanja i ovog prelaza bi inace bilo pregazeno (`cancelled` ->
        // `checked_in`). Nalaz Codex review-a na PR #6.
        $from = DB::transaction(function () use ($appointment, $to): AppointmentStatus {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! self::canTransition($locked, $to)) {
                $appointment->status = $from;

                throw InvalidAppointmentTransitionException::between((string) $appointment->id, $from, $to);
            }

            $locked->status = $to;
            $locked->save();
            $appointment->status = $to;

            return $from;
        });

        $this->auditLogger->record(new AuditEvent(
            action: 'appointment.status_changed',
            resourceType: 'appointments',
            resourceId: (string) $appointment->id,
            patientIdentityId: $appointment->patient_identity_id,
            purpose: 'scheduling',
            consentGrantId: null,
            result: 'success',
            context: ['from' => $from->value, 'to' => $to->value],
            actorUserId: $this->currentUser->id(),
            actingOrganizationId: $this->tenantContext->id() ?? $appointment->organization_id,
        ));

        if ($to === AppointmentStatus::Completed) {
            event(new AppointmentCompleted((string) $appointment->id));
        }

        return $appointment;
    }
}

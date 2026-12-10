<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Crm\ClientActivityRecorder;
use App\Events\AppointmentCompleted;
use App\Models\Appointment;

/**
 * CRM: zavrsen termin povecava broj posjeta klijenta i dodjeljuje bodove lojalnosti. Radi
 * sinhrono u istom tenant kontekstu u kojem je termin zavrsen.
 */
final class RecordCompletedVisit
{
    public function __construct(private readonly ClientActivityRecorder $recorder) {}

    public function handle(AppointmentCompleted $event): void
    {
        $appointment = Appointment::query()->find($event->appointmentId);

        if ($appointment instanceof Appointment) {
            $this->recorder->recordCompleted($appointment);
        }
    }
}

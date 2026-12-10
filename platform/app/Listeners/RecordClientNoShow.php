<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Crm\ClientActivityRecorder;
use App\Events\AppointmentNoShow;
use App\Models\Appointment;

/**
 * CRM: nedolazak ide u evidenciju klijenta i, po pragu biznisa, blokira online zakazivanje.
 */
final class RecordClientNoShow
{
    public function __construct(private readonly ClientActivityRecorder $recorder) {}

    public function handle(AppointmentNoShow $event): void
    {
        $appointment = Appointment::query()->find($event->appointmentId);

        if ($appointment instanceof Appointment) {
            $this->recorder->recordNoShow($appointment);
        }
    }
}

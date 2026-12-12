<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Tables\TableReservationNotifier;
use App\Events\AppointmentConfirmed;
use App\Mail\TableReservationMail;
use App\Models\Appointment;
use App\Models\TableReservation;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Potvrda rezervacije stola e-mailom (spec 006). Slusa isti dogadjaj kao potvrda termina; za termine bez reda `table_reservations`
 * ne radi nista (njih pokriva SendAppointmentConfirmationEmail). Walk-in nikad ne emituje dogadjaj.
 */
final class SendTableReservationConfirmation implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly TableReservationNotifier $notifier,
    ) {}

    public function handle(AppointmentConfirmed $event): void
    {
        if ($event->organizationId === null) {
            return;
        }

        $organizationId = $event->organizationId;

        DB::transaction(function () use ($event, $organizationId): void {
            $this->variable->set($organizationId);

            $this->tenant->runFor($organizationId, function () use ($event): void {
                $appointment = Appointment::query()->find($event->appointmentId);

                if ($appointment instanceof Appointment && TableReservation::query()->whereKey($appointment->id)->exists()) {
                    $this->notifier->send($appointment, TableReservationMail::CONFIRMED);
                }
            });
        });
    }
}

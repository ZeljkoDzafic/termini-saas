<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\CalendarSync\CalendarSyncService;
use App\Models\Appointment;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Gura promjenu termina u vanjski kalendar pruzaoca u pozadini (HTTP poziv ne smije usporiti ni oboriti
 * rezervaciju). Radnik u redu nema HTTP middleware: RLS varijabla se postavlja ovdje, u transakciji.
 */
final class PushAppointmentToCalendar implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $appointmentId, public readonly string $organizationId) {}

    public function handle(CalendarSyncService $sync, TenantContext $tenant, SetsPostgresTenantVariable $variable): void
    {
        DB::transaction(function () use ($sync, $tenant, $variable): void {
            $variable->set($this->organizationId);

            $tenant->runFor($this->organizationId, function () use ($sync): void {
                $appointment = Appointment::query()->find($this->appointmentId);

                if ($appointment instanceof Appointment) {
                    $sync->pushAppointment($appointment);
                }
            });
        });
    }
}

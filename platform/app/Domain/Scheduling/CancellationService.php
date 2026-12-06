<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentCancelled;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\ProviderBusyInterval;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\DB;

/**
 * T305: otkazan termin oslobadja rezervisane resurse (provider_busy_intervals/appointment_resources
 * -> active=false, oslobadjajuci prostor u availability racunu za druge upite) i po zelji ponudi
 * prvi slot pacijentu na waitlist_entries.
 */
final class CancellationService
{
    public function __construct(private readonly WaitlistService $waitlist) {}

    public function cancel(Appointment $appointment, string $reason = 'patient_request', bool $offerToWaitlist = true): ?WaitlistEntry
    {
        if ($appointment->status === AppointmentStatus::Cancelled) {
            return null;
        }

        DB::transaction(function () use ($appointment): void {
            $appointment->status = AppointmentStatus::Cancelled;
            $appointment->save();

            ProviderBusyInterval::query()
                ->where('appointment_id', $appointment->id)
                ->where('active', true)
                ->update(['active' => false]);

            AppointmentResource::query()
                ->where('appointment_id', $appointment->id)
                ->where('active', true)
                ->update(['active' => false]);
        });

        event(new AppointmentCancelled((string) $appointment->id, $reason));

        if (! $offerToWaitlist || $appointment->service_id === null) {
            return null;
        }

        return $this->waitlist->offerFirstMatch($appointment->service_id, $appointment->location_id);
    }
}

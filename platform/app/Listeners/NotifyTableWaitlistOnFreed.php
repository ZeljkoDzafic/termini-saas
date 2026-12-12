<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Tables\TableWaitlistService;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentNoShow;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\TableReservation;
use App\Support\Tenancy\TenantContext;
use Throwable;

/**
 * Oslobodjen sto (otkaz ili no-show rezervacije stola) javlja prvom na listi cekanja cije se potrebe mogu zadovoljiti (spec 006).
 * Radi samo u tenant kontekstu; greska slanja nikad ne smije prekinuti otkazivanje.
 */
final class NotifyTableWaitlistOnFreed
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly TableWaitlistService $waitlist,
    ) {}

    public function handleCancelled(AppointmentCancelled $event): void
    {
        $this->notify($event->appointmentId);
    }

    public function handleNoShow(AppointmentNoShow $event): void
    {
        $this->notify($event->appointmentId);
    }

    private function notify(string $appointmentId): void
    {
        if (! $this->tenant->has()) {
            return;
        }

        try {
            $appointment = Appointment::query()->find($appointmentId);

            if (! $appointment instanceof Appointment || ! TableReservation::query()->whereKey($appointment->id)->exists()) {
                return;
            }

            $location = Location::query()->with('organization')->find($appointment->location_id);
            $start = $appointment->slot->start;

            if ($location instanceof Location && $start !== null && $start->isFuture()) {
                $this->waitlist->notifyFreed($location, $start->setTimezone($location->timezone)->toDateString());
            }
        } catch (Throwable) {
            // Obavijest je dodatna; otkazivanje je vec zavrseno.
        }
    }
}

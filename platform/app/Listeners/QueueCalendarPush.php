<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\CalendarSync\CalendarSyncFeature;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentConfirmed;
use App\Events\AppointmentNoShow;
use App\Events\AppointmentRescheduled;
use App\Jobs\PushAppointmentToCalendar;
use App\Support\Tenancy\TenantContext;

/**
 * Promjena termina (potvrda, pomjeranje, otkaz, nedolazak) -> push u vanjski kalendar pruzaoca, ali
 * samo kad je Google sinhronizacija ukljucena (feature flag + kredencijali u okruzenju) i postoji
 * tenant kontekst. Dogadjaji koji ne nose organizaciju je uzimaju iz tekuceg konteksta.
 */
final class QueueCalendarPush
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handleConfirmed(AppointmentConfirmed $event): void
    {
        $this->queue($event->appointmentId, $event->organizationId);
    }

    public function handleRescheduled(AppointmentRescheduled $event): void
    {
        $this->queue($event->appointmentId);
    }

    public function handleCancelled(AppointmentCancelled $event): void
    {
        $this->queue($event->appointmentId);
    }

    public function handleNoShow(AppointmentNoShow $event): void
    {
        $this->queue($event->appointmentId);
    }

    private function queue(string $appointmentId, ?string $organizationId = null): void
    {
        $organizationId ??= $this->tenant->id();

        if ($organizationId === null || ! CalendarSyncFeature::googleEnabled()) {
            return;
        }

        PushAppointmentToCalendar::dispatch($appointmentId, $organizationId)->afterCommit();
    }
}

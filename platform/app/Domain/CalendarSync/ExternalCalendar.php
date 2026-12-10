<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;

/**
 * Adapter prema vanjskom kalendaru (Google danas; Microsoft/Apple CalDAV kasnije iza istog
 * interfejsa). CalendarSyncService zavisi samo od ovoga, pa se u testovima vezuje fake.
 *
 * Implementacija baca CalendarSyncException kad vanjski servis odbije poziv; ne smije logovati
 * tokene, tijelo odgovora ni sadrzaj dogadjaja.
 */
interface ExternalCalendar
{
    /** @return string ID kreiranog vanjskog dogadjaja */
    public function createEvent(CalendarConnection $connection, ExternalEvent $event): string;

    public function updateEvent(CalendarConnection $connection, string $externalEventId, ExternalEvent $event): void;

    public function deleteEvent(CalendarConnection $connection, string $externalEventId): void;

    /**
     * @return list<ExternalBusyBlock>
     */
    public function listBusy(CalendarConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array;
}

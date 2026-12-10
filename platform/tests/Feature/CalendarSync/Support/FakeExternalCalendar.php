<?php

declare(strict_types=1);

namespace Tests\Feature\CalendarSync\Support;

use App\Domain\CalendarSync\CalendarSyncException;
use App\Domain\CalendarSync\ExternalBusyBlock;
use App\Domain\CalendarSync\ExternalCalendar;
use App\Domain\CalendarSync\ExternalEvent;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;

/**
 * Fake vanjskog kalendara: pamti pozive, daje fiksna zauzeca i moze simulirati greske (bez mreze i
 * bez ikakvih kredencijala).
 */
final class FakeExternalCalendar implements ExternalCalendar
{
    /** @var array<string, ExternalEvent> externalId => event */
    public array $events = [];

    /** @var list<string> */
    public array $calls = [];

    /** @var list<ExternalBusyBlock> */
    public array $busy = [];

    public bool $fail = false;

    private int $sequence = 0;

    public function createEvent(CalendarConnection $connection, ExternalEvent $event): string
    {
        $this->guard('create');
        $id = 'ext-'.(++$this->sequence);
        $this->events[$id] = $event;
        $this->calls[] = 'create:'.$id;

        return $id;
    }

    public function updateEvent(CalendarConnection $connection, string $externalEventId, ExternalEvent $event): void
    {
        $this->guard('update');
        $this->events[$externalEventId] = $event;
        $this->calls[] = 'update:'.$externalEventId;
    }

    public function deleteEvent(CalendarConnection $connection, string $externalEventId): void
    {
        $this->guard('delete');
        unset($this->events[$externalEventId]);
        $this->calls[] = 'delete:'.$externalEventId;
    }

    public function listBusy(CalendarConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->guard('list');
        $this->calls[] = 'list';

        return $this->busy;
    }

    private function guard(string $op): void
    {
        if ($this->fail) {
            throw new CalendarSyncException('Fake: '.$op.' odbijen.');
        }
    }
}

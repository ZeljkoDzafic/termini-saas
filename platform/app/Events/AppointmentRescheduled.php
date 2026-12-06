<?php

declare(strict_types=1);

namespace App\Events;

use App\Support\Database\Values\TimeRange;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan iz App\Domain\Availability\RescheduleWorkflow kad je termin
 * pogodjen zatvaranjem/odsustvom pomjeren na novi slot (ProposeReschedule rezolucija) — ADR-0011.
 */
final class AppointmentRescheduled
{
    use Dispatchable;

    public function __construct(
        public readonly string $appointmentId,
        public readonly TimeRange $oldSlot,
        public readonly TimeRange $newSlot,
    ) {}
}

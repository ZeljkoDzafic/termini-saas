<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi" / ADR-0010. Emitovan iz App\Domain\Emergency\DutyShiftService::publish()
 * kad dezurna smjena postane javno vidljiva.
 */
final class DutyShiftPublished
{
    use Dispatchable;

    public function __construct(public readonly string $dutyShiftId) {}
}

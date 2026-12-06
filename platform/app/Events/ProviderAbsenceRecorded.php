<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan iz App\Domain\Availability\AbsenceService kad je odsustvo
 * upisano. $clippedToEngagementEnd = true znaci da je trazeni kraj odsustva bio nakon kraja
 * angazmana pa je skracen (AVAILABILITY-CLOSURES.md edge case) — osoblje treba biti upozoreno.
 */
final class ProviderAbsenceRecorded
{
    use Dispatchable;

    public function __construct(
        public readonly string $absenceId,
        public readonly bool $clippedToEngagementEnd,
    ) {}
}

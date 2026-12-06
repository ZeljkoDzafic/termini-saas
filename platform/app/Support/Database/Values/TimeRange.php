<?php

declare(strict_types=1);

namespace App\Support\Database\Values;

use Carbon\CarbonImmutable;

/**
 * Value object za PostgreSQL `tstzrange`. Granica NULL znaci neogranicen interval
 * (npr. `[2026-07-27 10:00+00,)` — otvoreno od datuma pa nadalje).
 */
final readonly class TimeRange
{
    public function __construct(
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public bool $startInclusive = true,
        public bool $endInclusive = false,
    ) {}
}

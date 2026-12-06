<?php

declare(strict_types=1);

namespace App\Support\Database\Values;

use Carbon\CarbonImmutable;

/**
 * Value object za PostgreSQL `daterange`. PostgreSQL kanonizuje daterange na poluotvoren oblik
 * `[donja,gornja)` bez obzira kako je unesen, pa ce startInclusive uvijek biti true, a
 * endInclusive uvijek false nakon citanja iz baze.
 */
final readonly class DateRange
{
    public function __construct(
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public bool $startInclusive = true,
        public bool $endInclusive = false,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use Carbon\CarbonImmutable;

/**
 * Zauzece procitano iz vanjskog kalendara. `ours` = dogadjaj je nastao iz naseg termina (ne uvozi se
 * nazad kao odsustvo, inace bi termin blokirao sam sebe).
 */
final readonly class ExternalBusyBlock
{
    public function __construct(
        public string $externalId,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public bool $ours,
    ) {}
}

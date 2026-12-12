<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use Carbon\CarbonImmutable;

/**
 * Jedan slobodan termin za rezervaciju stola: pocetak/kraj boravka (UTC), smjena i dodijeljeni stolovi.
 * `tableIds` je prazan samo kad je `overbooked` (rezervacija iznad kapaciteta, osoblje dodjeljuje sto naknadno).
 */
final readonly class TableSlot
{
    /**
     * @param  list<string>  $tableIds
     */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $windowEnd,
        public ?string $shiftId,
        public array $tableIds,
        public bool $overbooked = false,
    ) {}

    public function isCombination(): bool
    {
        return count($this->tableIds) > 1;
    }
}

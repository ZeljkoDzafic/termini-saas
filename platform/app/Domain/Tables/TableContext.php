<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Models\TableSetting;
use App\Models\TableShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ucitano stanje jednog dana lokacije za racun dostupnosti (jedan upit po izvoru, ne po slotu).
 *
 * @internal
 */
final readonly class TableContext
{
    /**
     * @param  Collection<int, TableShift>  $shifts
     * @param  list<TableUnit>  $tables
     * @param  array<string, list<string>>  $adjacency
     * @param  array<string, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>  $busy
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $closures
     * @param  array<int, array{party: int, shift: string|null, start: CarbonImmutable, end: CarbonImmutable}>  $reservations
     */
    public function __construct(
        public CarbonImmutable $day,
        public string $timezone,
        public TableSetting $settings,
        public Collection $shifts,
        public array $tables,
        public array $adjacency,
        public array $busy,
        public array $closures,
        public array $reservations,
        public int $capacity,
    ) {}

    public function busy(string $tableId, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        foreach ($this->busy[$tableId] ?? [] as [$s, $e]) {
            if ($s->lessThan($to) && $e->greaterThan($from)) {
                return true;
            }
        }

        return false;
    }

    public function closed(CarbonImmutable $from, CarbonImmutable $to): bool
    {
        foreach ($this->closures as [$s, $e]) {
            if ($s->lessThan($to) && $e->greaterThan($from)) {
                return true;
            }
        }

        return false;
    }

    public function coversInShift(string $shiftId): int
    {
        $sum = 0;

        foreach ($this->reservations as $r) {
            if ($r['shift'] === $shiftId) {
                $sum += $r['party'];
            }
        }

        return $sum;
    }

    public function seatsBooked(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $sum = 0;

        foreach ($this->reservations as $r) {
            if ($r['start']->lessThan($to) && $r['end']->greaterThan($from)) {
                $sum += $r['party'];
            }
        }

        return $sum;
    }
}

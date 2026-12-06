<?php

declare(strict_types=1);

namespace Tests\Unit\Availability;

use App\Domain\Availability\IntervalSet;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use LogicException;
use Tests\TestCase;

/**
 * IntervalSet je srce availability enginea (ADR-0011). Ovi testovi ne diraju bazu — cista
 * algebra nad TimeRange vrijednosnim objektima, iscrpno po granicnim slucajevima.
 */
final class IntervalSetTest extends TestCase
{
    private function range(string $start, string $end): TimeRange
    {
        return new TimeRange(
            CarbonImmutable::parse($start, 'UTC'),
            CarbonImmutable::parse($end, 'UTC'),
        );
    }

    /**
     * TimeRange::$start je nullable na nivou tipa (otvoren interval) — svi testovi ovdje grade
     * opsege iskljucivo preko range() sa oba konkretna kraja, pa je vrijednost uvijek prisutna;
     * ovaj helper to cini eksplicitnim za PHPStan bez oslanjanja na phpstan-phpunit ekstenziju
     * (nije instalirana) za suzavanje tipa preko assertNotNull().
     */
    private function start(TimeRange $range): CarbonImmutable
    {
        return $range->start ?? throw new LogicException('Ocekivan je range() sa konkretnim pocetkom u ovom testu.');
    }

    private function end(TimeRange $range): CarbonImmutable
    {
        return $range->end ?? throw new LogicException('Ocekivan je range() sa konkretnim krajem u ovom testu.');
    }

    public function test_empty_set_is_empty(): void
    {
        $this->assertTrue(IntervalSet::empty()->isEmpty());
        $this->assertSame([], IntervalSet::empty()->ranges());
    }

    public function test_normalize_merges_touching_intervals(): void
    {
        $set = IntervalSet::fromRanges([
            $this->range('2026-01-01 10:00', '2026-01-01 12:00'),
            $this->range('2026-01-01 12:00', '2026-01-01 14:00'),
        ])->normalize();

        $ranges = $set->ranges();
        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 10:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 14:00', 'UTC')));
    }

    public function test_normalize_merges_overlapping_intervals(): void
    {
        $set = IntervalSet::fromRanges([
            $this->range('2026-01-01 10:00', '2026-01-01 13:00'),
            $this->range('2026-01-01 12:00', '2026-01-01 14:00'),
        ])->normalize();

        $ranges = $set->ranges();
        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 10:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 14:00', 'UTC')));
    }

    public function test_normalize_keeps_disjoint_intervals_separate(): void
    {
        $set = IntervalSet::fromRanges([
            $this->range('2026-01-01 10:00', '2026-01-01 11:00'),
            $this->range('2026-01-01 12:00', '2026-01-01 13:00'),
        ])->normalize();

        $this->assertCount(2, $set->ranges());
    }

    public function test_normalize_collapses_nested_interval(): void
    {
        // Jedan interval potpuno obuhvata drugi.
        $set = IntervalSet::fromRanges([
            $this->range('2026-01-01 08:00', '2026-01-01 18:00'),
            $this->range('2026-01-01 10:00', '2026-01-01 12:00'),
        ])->normalize();

        $ranges = $set->ranges();
        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 18:00', 'UTC')));
    }

    public function test_normalize_collapses_identical_intervals(): void
    {
        $set = IntervalSet::fromRanges([
            $this->range('2026-01-01 08:00', '2026-01-01 12:00'),
            $this->range('2026-01-01 08:00', '2026-01-01 12:00'),
        ])->normalize();

        $this->assertCount(1, $set->ranges());
    }

    public function test_of_normalizes_unsorted_input(): void
    {
        $set = IntervalSet::of(
            $this->range('2026-01-01 14:00', '2026-01-01 16:00'),
            $this->range('2026-01-01 08:00', '2026-01-01 10:00'),
        );

        $ranges = $set->ranges();
        $this->assertCount(2, $ranges);
        $this->assertTrue($this->start($ranges[0])->lessThan($this->start($ranges[1])));
    }

    public function test_union_combines_and_merges(): void
    {
        $a = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));
        $b = IntervalSet::of($this->range('2026-01-01 11:00', '2026-01-01 16:00'));

        $ranges = $a->union($b)->ranges();

        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 16:00', 'UTC')));
    }

    public function test_union_with_empty_set_is_identity(): void
    {
        $a = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        $this->assertCount(1, $a->union(IntervalSet::empty())->ranges());
    }

    public function test_intersect_returns_overlap_only(): void
    {
        $a = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));
        $b = IntervalSet::of($this->range('2026-01-01 10:00', '2026-01-01 16:00'));

        $ranges = $a->intersect($b)->ranges();

        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 10:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
    }

    public function test_intersect_of_disjoint_sets_is_empty(): void
    {
        $a = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 09:00'));
        $b = IntervalSet::of($this->range('2026-01-01 10:00', '2026-01-01 11:00'));

        $this->assertTrue($a->intersect($b)->isEmpty());
    }

    public function test_intersect_with_containing_interval_returns_smaller(): void
    {
        $outer = IntervalSet::of($this->range('2026-01-01 00:00', '2026-01-01 23:59'));
        $inner = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        $ranges = $outer->intersect($inner)->ranges();

        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
    }

    public function test_subtract_removes_middle_chunk_and_leaves_two_fragments(): void
    {
        $whole = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 18:00'));
        $lunch = IntervalSet::of($this->range('2026-01-01 12:00', '2026-01-01 13:00'));

        $ranges = $whole->subtract($lunch)->ranges();

        $this->assertCount(2, $ranges);
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
        $this->assertTrue($this->start($ranges[1])->equalTo(CarbonImmutable::parse('2026-01-01 13:00', 'UTC')));
    }

    public function test_subtract_of_entire_range_leaves_empty(): void
    {
        $whole = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 18:00'));
        $closure = IntervalSet::of($this->range('2026-01-01 00:00', '2026-01-02 00:00'));

        $this->assertTrue($whole->subtract($closure)->isEmpty());
    }

    public function test_subtract_of_identical_range_leaves_empty(): void
    {
        $whole = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 18:00'));
        $same = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 18:00'));

        $this->assertTrue($whole->subtract($same)->isEmpty());
    }

    public function test_subtract_of_non_overlapping_leaves_unchanged(): void
    {
        $whole = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));
        $elsewhere = IntervalSet::of($this->range('2026-01-01 14:00', '2026-01-01 15:00'));

        $ranges = $whole->subtract($elsewhere)->ranges();

        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
    }

    public function test_subtract_removing_start_edge_only(): void
    {
        $whole = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));
        $edge = IntervalSet::of($this->range('2026-01-01 07:00', '2026-01-01 09:00'));

        $ranges = $whole->subtract($edge)->ranges();

        $this->assertCount(1, $ranges);
        $this->assertTrue($this->start($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 09:00', 'UTC')));
        $this->assertTrue($this->end($ranges[0])->equalTo(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
    }

    public function test_split_produces_consecutive_non_overlapping_slots(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 09:00'));

        $slots = $set->split(20);

        $this->assertCount(3, $slots);
        $this->assertTrue($this->start($slots[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($this->end($slots[0])->equalTo(CarbonImmutable::parse('2026-01-01 08:20', 'UTC')));
        $this->assertTrue($this->end($slots[2])->equalTo(CarbonImmutable::parse('2026-01-01 09:00', 'UTC')));
    }

    public function test_split_discards_remainder_shorter_than_requested_duration(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 08:50'));

        $slots = $set->split(30);

        // 50 minuta / 30 minuta = jedan puni slot; preostalih 20 minuta se odbacuje.
        $this->assertCount(1, $slots);
    }

    public function test_contains_instant_true_inside_and_false_at_exclusive_end(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        $this->assertTrue($set->containsInstant(CarbonImmutable::parse('2026-01-01 08:00', 'UTC')));
        $this->assertTrue($set->containsInstant(CarbonImmutable::parse('2026-01-01 11:59:59', 'UTC')));
        $this->assertFalse($set->containsInstant(CarbonImmutable::parse('2026-01-01 12:00', 'UTC')));
        $this->assertFalse($set->containsInstant(CarbonImmutable::parse('2026-01-01 07:59:59', 'UTC')));
    }

    public function test_overnight_shift_is_a_single_continuous_interval(): void
    {
        // Dezurna smjena 22:00-02:00 (ADR-0010): "otvoreno" u 01:00 mora biti true.
        $set = IntervalSet::of($this->range('2026-01-01 22:00', '2026-01-02 02:00'));

        $this->assertTrue($set->containsInstant(CarbonImmutable::parse('2026-01-02 01:00', 'UTC')));
        $this->assertCount(1, $set->ranges());
    }

    public function test_total_minutes_sums_all_ranges(): void
    {
        $set = IntervalSet::of(
            $this->range('2026-01-01 08:00', '2026-01-01 09:00'),
            $this->range('2026-01-01 14:00', '2026-01-01 14:30'),
        );

        $this->assertSame(90, $set->totalMinutes());
    }

    /**
     * BookingService::confirm() korak 7 (Ustav §5) oslanja se na covers() da provjeri da je
     * pruzalac/resurs slobodan tokom CIJELOG trazenog prozora, ne samo djelimicno.
     */
    public function test_covers_returns_true_only_when_window_is_fully_contained(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        $this->assertTrue($set->covers($this->range('2026-01-01 09:00', '2026-01-01 10:00')));
        $this->assertTrue($set->covers($this->range('2026-01-01 08:00', '2026-01-01 12:00')));
    }

    public function test_covers_returns_false_when_window_only_partially_overlaps(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        // Prozor koji djelimicno strci van skupa (zavrsava nakon 12:00) — ima "rupu" od 12:00 do
        // 13:00 koju skup ne pokriva, pa covers() mora vratiti false, iako se dio poklapa.
        $this->assertFalse($set->covers($this->range('2026-01-01 11:00', '2026-01-01 13:00')));
    }

    public function test_covers_returns_false_when_window_is_split_by_a_gap_inside_the_set(): void
    {
        // Skup ima rupu 12:00-13:00 (npr. pauza za rucak) — prozor koji je premoscuje nikad nije
        // u potpunosti pokriven, iako su oba ruba prozora unutar po jednog fragmenta skupa.
        $set = IntervalSet::of(
            $this->range('2026-01-01 08:00', '2026-01-01 12:00'),
            $this->range('2026-01-01 13:00', '2026-01-01 18:00'),
        );

        $this->assertFalse($set->covers($this->range('2026-01-01 11:00', '2026-01-01 14:00')));
    }

    public function test_covers_returns_false_for_unbounded_window(): void
    {
        $set = IntervalSet::of($this->range('2026-01-01 08:00', '2026-01-01 12:00'));

        $unbounded = new TimeRange(CarbonImmutable::parse('2026-01-01 08:00', 'UTC'), null);

        $this->assertFalse($set->covers($unbounded));
    }
}

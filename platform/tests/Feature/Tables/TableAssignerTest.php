<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Tables\TableAssigner;
use App\Domain\Tables\TableUnit;
use PHPUnit\Framework\TestCase;

/**
 * Spec 006: cista dodjela stola ili kombinacije susjednih stolova (bez baze).
 */
final class TableAssignerTest extends TestCase
{
    private function t(string $id, int $min, int $max, string $area = 'a', bool $combinable = true, int $pos = 0): TableUnit
    {
        return new TableUnit($id, $area, $min, $max, $combinable, $pos, $id);
    }

    public function test_picks_the_single_table_with_the_least_surplus(): void
    {
        $free = [$this->t('big', 4, 8), $this->t('mid', 2, 4), $this->t('small', 1, 2)];

        $this->assertSame(['small'], TableAssigner::assign($free, [], 2));
        $this->assertSame(['mid'], TableAssigner::assign($free, [], 3));
        $this->assertSame(['big'], TableAssigner::assign($free, [], 6));
    }

    public function test_respects_minimum_capacity_of_a_table(): void
    {
        $this->assertNull(TableAssigner::assign([$this->t('big', 4, 8)], [], 2));
        $this->assertSame(['big'], TableAssigner::assign([$this->t('big', 4, 8)], [], 4));
    }

    public function test_combines_adjacent_tables_when_no_single_table_fits(): void
    {
        $free = [$this->t('a', 2, 4), $this->t('b', 2, 4), $this->t('c', 2, 4)];
        $adjacency = ['a' => ['b'], 'b' => ['a', 'c'], 'c' => ['b']];

        $this->assertSame(['a', 'b'], TableAssigner::assign($free, $adjacency, 6));
    }

    public function test_never_combines_tables_that_are_not_adjacent(): void
    {
        $free = [$this->t('a', 2, 4), $this->t('b', 2, 4)];

        $this->assertNull(TableAssigner::assign($free, [], 6));
    }

    public function test_combination_is_minimal_and_prefers_fewer_tables_then_less_surplus(): void
    {
        $free = [$this->t('a', 1, 2), $this->t('b', 1, 2), $this->t('c', 2, 4), $this->t('d', 2, 4)];
        $adjacency = ['a' => ['b', 'c'], 'b' => ['a'], 'c' => ['a', 'd'], 'd' => ['c']];

        // 6 gostiju: c+d = 8 (2 stola), a+c = 6 (2 stola, nema viska) -> a+c; tri stola nikad kad dva stanu.
        $this->assertSame(['a', 'c'], TableAssigner::assign($free, $adjacency, 6));
        // Superfluan sto nije dozvoljen: 5 gostiju ne smije dobiti a+b+c ako a+c ili c+d stanu.
        $result = TableAssigner::assign($free, $adjacency, 5);
        $this->assertNotNull($result);
        $this->assertCount(2, $result);
    }

    public function test_does_not_combine_across_areas_or_non_combinable_tables(): void
    {
        $free = [$this->t('a', 2, 4, 'hall'), $this->t('b', 2, 4, 'terrace')];
        $this->assertNull(TableAssigner::assign($free, ['a' => ['b'], 'b' => ['a']], 6));

        $free = [$this->t('a', 2, 4, 'hall', false), $this->t('b', 2, 4, 'hall')];
        $this->assertNull(TableAssigner::assign($free, ['a' => ['b'], 'b' => ['a']], 6));
    }

    public function test_respects_max_combined_tables_and_combine_flag(): void
    {
        $free = [$this->t('a', 1, 2), $this->t('b', 1, 2), $this->t('c', 1, 2), $this->t('d', 1, 2)];
        $adjacency = ['a' => ['b'], 'b' => ['a', 'c'], 'c' => ['b', 'd'], 'd' => ['c']];

        $this->assertNull(TableAssigner::assign($free, $adjacency, 7, true, 3));
        $this->assertCount(4, TableAssigner::assign($free, $adjacency, 7, true, 4) ?? []);
        $this->assertNull(TableAssigner::assign($free, $adjacency, 4, false, 3));
    }
}

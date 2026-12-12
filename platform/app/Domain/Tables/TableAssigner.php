<?php

declare(strict_types=1);

namespace App\Domain\Tables;

/**
 * Cista (bez baze) dodjela stola ili kombinacije susjednih stolova za drustvo.
 *
 * Pravila (spec 006, odluke D4-D6):
 *  1. jedan sto sa `min <= gostiju <= max`, najmanji visak mjesta (pa pozicija, oznaka, id);
 *  2. inace kombinacija SUSJEDNIH stolova iste zone (povezan podgraf, najvise `maxCombined`), samo MINIMALNA: izbacivanjem bilo kojeg
 *     stola drustvo vise ne staje (nema suvisnog stola); redoslijed: manje stolova, manji visak, stabilan kljuc.
 * Slobodni stolovi su vec filtrirani (aktivni, bez preklapanja); ovdje se ne cita nista.
 */
final class TableAssigner
{
    private const int MAX_SUBSETS = 3000;

    /**
     * @param  list<TableUnit>  $free
     * @param  array<string, list<string>>  $adjacency  id stola => id-ovi susjednih stolova
     * @return list<string>|null id-ovi dodijeljenih stolova ili null kad nema rjesenja
     */
    public static function assign(array $free, array $adjacency, int $party, bool $combine = true, int $maxCombined = 3): ?array
    {
        if ($party < 1) {
            return null;
        }

        $singles = array_values(array_filter($free, static fn (TableUnit $t): bool => $t->min <= $party && $party <= $t->max));

        if ($singles !== []) {
            usort($singles, static fn (TableUnit $a, TableUnit $b): int => [$a->max - $party, $a->position, $a->label, $a->id] <=> [$b->max - $party, $b->position, $b->label, $b->id]);

            return [$singles[0]->id];
        }

        if (! $combine || $maxCombined < 2) {
            return null;
        }

        return self::combination($free, $adjacency, $party, $maxCombined);
    }

    /**
     * @param  list<TableUnit>  $free
     * @param  array<string, list<string>>  $adjacency
     * @return list<string>|null
     */
    private static function combination(array $free, array $adjacency, int $party, int $maxCombined): ?array
    {
        /** @var array<string, TableUnit> $byId */
        $byId = [];

        foreach ($free as $table) {
            if ($table->combinable) {
                $byId[$table->id] = $table;
            }
        }

        if (count($byId) < 2) {
            return null;
        }

        ksort($byId);
        $level = [];

        foreach (array_keys($byId) as $id) {
            $level[$id] = [$id];
        }

        $best = null;
        $bestScore = null;
        $seen = 0;

        for ($size = 2; $size <= $maxCombined; $size++) {
            $next = [];

            foreach ($level as $members) {
                foreach ($members as $member) {
                    foreach ($adjacency[$member] ?? [] as $neighbour) {
                        if (! isset($byId[$neighbour]) || in_array($neighbour, $members, true) || $byId[$neighbour]->areaId !== $byId[$member]->areaId) {
                            continue;
                        }

                        $candidate = [...$members, $neighbour];
                        sort($candidate);
                        $key = implode('|', $candidate);

                        if (isset($next[$key])) {
                            continue;
                        }

                        $next[$key] = $candidate;

                        if (++$seen > self::MAX_SUBSETS) {
                            break 4;
                        }

                        $score = self::score($candidate, $byId, $party);

                        if ($score !== null && ($bestScore === null || $score < $bestScore)) {
                            $best = $candidate;
                            $bestScore = $score;
                        }
                    }
                }
            }

            if ($next === []) {
                break;
            }

            $level = $next;
        }

        if ($best === null) {
            return null;
        }

        usort($best, static fn (string $a, string $b): int => [$byId[$a]->position, $byId[$a]->label, $a] <=> [$byId[$b]->position, $byId[$b]->label, $b]);

        return $best;
    }

    /**
     * @param  list<string>  $members
     * @param  array<string, TableUnit>  $byId
     * @return array{0: int, 1: int, 2: string}|null
     */
    private static function score(array $members, array $byId, int $party): ?array
    {
        $sum = 0;

        foreach ($members as $id) {
            $sum += $byId[$id]->max;
        }

        if ($sum < $party) {
            return null;
        }

        foreach ($members as $id) {
            if ($sum - $byId[$id]->max >= $party) {
                return null;
            }
        }

        return [count($members), $sum - $party, implode('|', $members)];
    }
}

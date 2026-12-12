<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use Carbon\CarbonImmutable;

/**
 * Tipizirano citanje vrijednosti iz sirovih redova (DB::table) i datuma lokalnog dana.
 */
final class Row
{
    public static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    public static function int(mixed $v): int
    {
        return is_numeric($v) ? (int) $v : 0;
    }

    public static function time(mixed $v): CarbonImmutable
    {
        return CarbonImmutable::parse(self::str($v))->utc();
    }

    /**
     * Pocetak lokalnog dana za `Y-m-d`, ili null kad datum nije ispravan.
     */
    public static function day(string $date, string $timezone): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($date, $timezone)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}

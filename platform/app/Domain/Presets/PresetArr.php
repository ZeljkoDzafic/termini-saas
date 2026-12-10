<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Tipizirani pristup razrijesenom presetu (niz sa mixed vrijednostima): svaki getter vraca tacan tip
 * ili sigurnu podrazumijevanu vrijednost. Validator je vec odbacio neispravan preset, pa su
 * podrazumijevane vrijednosti samo zastita tipova.
 */
final class PresetArr
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function rows(mixed $value): array
    {
        $rows = [];

        foreach (is_array($value) ? $value : [] as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<array-key, mixed>  $source
     */
    public static function str(array $source, string $key, string $default = ''): string
    {
        $value = $source[$key] ?? null;

        return is_string($value) ? $value : (is_int($value) || is_float($value) ? (string) $value : $default);
    }

    /**
     * @param  array<array-key, mixed>  $source
     */
    public static function int(array $source, string $key, int $default = 0): int
    {
        $value = $source[$key] ?? null;

        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : $default);
    }

    /**
     * @param  array<array-key, mixed>  $source
     */
    public static function bool(array $source, string $key, bool $default = false): bool
    {
        $value = $source[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }

    /**
     * @param  array<array-key, mixed>  $source
     * @return list<string>
     */
    public static function strings(array $source, string $key): array
    {
        $value = $source[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @param  array<array-key, mixed>  $source
     * @return array<string, mixed>
     */
    public static function map(array $source, string $key): array
    {
        $value = $source[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        $out = [];

        foreach ($value as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }
}

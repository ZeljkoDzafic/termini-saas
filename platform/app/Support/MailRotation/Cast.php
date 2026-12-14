<?php

namespace App\Support\MailRotation;

/** Lossless-or-default scalar conversions for untyped sources (config, cache, DB rows), so strict static analysis passes without blanket casts. */
final class Cast
{
    public static function int(mixed $v, int $default = 0): int
    {
        return is_int($v) ? $v : (is_numeric($v) || is_bool($v) ? (int) $v : $default);
    }

    public static function float(mixed $v, float $default = 0.0): float
    {
        return is_float($v) ? $v : (is_numeric($v) || is_bool($v) ? (float) $v : $default);
    }

    public static function nullableString(mixed $v): ?string
    {
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function string(mixed $v, string $default = ''): string
    {
        return is_string($v) ? $v : (is_scalar($v) || $v instanceof \Stringable ? (string) $v : $default);
    }
}

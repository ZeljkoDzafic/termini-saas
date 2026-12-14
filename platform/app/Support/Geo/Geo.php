<?php

namespace App\Support\Geo;

/** Small static helpers around the geo config (mode, locales). */
final class Geo
{
    public const MODE_SERBIA = 'serbia';

    public const MODE_SEPARATE = 'separate';

    /** serbia (default) or separate; unknown values fall back to serbia. */
    public static function mode(): string
    {
        return config('geo.kosovo_mode') === self::MODE_SEPARATE ? self::MODE_SEPARATE : self::MODE_SERBIA;
    }

    public static function normalizeLocale(?string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale ?? app()->getLocale()));
    }

    public static function isCyrillicLocale(string $normalizedLocale): bool
    {
        $list = array_map(fn ($l) => strtolower(str_replace('_', '-', (string) $l)), (array) config('geo.cyrillic_locales', []));

        return in_array($normalizedLocale, $list, true) || str_ends_with($normalizedLocale, '-cyrl');
    }
}

<?php

namespace App\Support\Geo;

/** Small static helpers around the geo config (locales). */
final class Geo
{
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

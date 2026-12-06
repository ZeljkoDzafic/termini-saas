<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Kategorija usluge je slobodan tekst (postojeci podaci ostaju validni), ali poznati kodovi
 * (seed, uvoz, prijedlozi u formi) se pacijentu i osoblju prikazuju prevedeni. Nepoznata
 * vrijednost koju je ordinacija sama upisala prikazuje se doslovno.
 */
final class ServiceCategory
{
    public const CODES = [
        'general', 'diagnostics', 'hygiene', 'restorative', 'endodontics', 'periodontics',
        'surgery', 'implantology', 'prosthetics', 'orthodontics', 'pediatric', 'cosmetic', 'emergency',
    ];

    public static function label(?string $value, ?string $locale = null): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $code = strtolower(trim($value));

        if (! in_array($code, self::CODES, true)) {
            return $value;
        }

        $label = __('ui.service_category_'.$code, [], $locale);

        return is_string($label) ? $label : $value;
    }

    /**
     * Obrnuto od label(): preveden naziv iz bilo kog jezika (prijedlog iz forme) vraca se u kod,
     * da se ista kategorija ne cuva na sedam nacina. Slobodan tekst ostaje kakav jeste.
     */
    public static function codeFor(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $needle = mb_strtolower(trim($value));

        if (in_array($needle, self::CODES, true)) {
            return $needle;
        }

        foreach (['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'] as $locale) {
            foreach (self::CODES as $code) {
                if (mb_strtolower((string) self::label($code, $locale)) === $needle) {
                    return $code;
                }
            }
        }

        return trim($value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $options = [];

        foreach (self::CODES as $code) {
            $options[$code] = (string) self::label($code, $locale);
        }

        return $options;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

/**
 * Zajednicki fallback mehanizam za lokalizovana `jsonb` polja (bio stomatologa, javne poruke o
 * zatvaranju, nazivi usluga, sistemska obavjestenja) — LANGUAGES-I18N.md "Lokalizacija sadrzaja":
 * "Isti mehanizam za sve module, ne poseban po funkciji." Fallback: trazeni jezik -> fallback
 * organizacije/UI locale -> engleski -> prvi dostupni.
 */
final class LocalizedField
{
    public const string DEFAULT_FALLBACK_LANGUAGE = 'en';

    /**
     * @param  array<string, string>  $localized
     */
    public static function resolve(
        array $localized,
        string $preferredLanguage,
        string $fallbackLanguage = self::DEFAULT_FALLBACK_LANGUAGE,
    ): ?string {
        foreach ([$preferredLanguage, $fallbackLanguage, self::DEFAULT_FALLBACK_LANGUAGE] as $candidate) {
            if (isset($localized[$candidate]) && $localized[$candidate] !== '') {
                return $localized[$candidate];
            }
        }

        foreach ($localized as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}

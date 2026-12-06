<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

/**
 * UI locale — jezik INTERFEJSA platforme (dugmici, forme, sistemske poruke), `users.locale`
 * (FR-011). NIJE isto sto i jezik usluge (App\Models\ProviderLanguage / App\Models\LocationLanguage) —
 * vidi ADR-0012 "Govoreni jezik odvojen od UI locale" i LANGUAGES-I18N.md.
 *
 * Primjer razlike (ADR-0012): pacijent iz Hrvatske gleda UI na `hr`, ali trazi ordinaciju koja
 * govori njemacki (`?lang=de` filtrira `location_languages`, NIKAD `users.locale`).
 *
 * Tacno 6 vrijednosti (FR-011): bs, sr, hr, sl, mk, en. `provider_languages`/`location_languages`
 * prihvataju pun ISO 639-1 skup (vidi Iso6391Languages) i namjerno NISU ogranicene na ovaj enum.
 */
enum UiLocale: string
{
    case Bosnian = 'bs';
    case Serbian = 'sr';
    case Croatian = 'hr';
    case Slovenian = 'sl';
    case Macedonian = 'mk';
    case English = 'en';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

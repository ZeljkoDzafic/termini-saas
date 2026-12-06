<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

use App\Models\Location;
use App\Models\LocationLanguage;

/**
 * Jezik je FILTER, nikad placeni boost (ADR-0012, LANGUAGES-I18N.md "Filter i badge u
 * direktorijumu", DENTIST-PROFILES.md "Povjerenje i ranking"): "sponzorisan rezultat koji ne
 * govori trazeni jezik... se jednostavno ne prikazuje kad je filter aktivan, bez izuzetka za
 * oglasivace." Ova klasa NAMJERNO nema metodu koja vraca bod/skor — samo prolaz/ne-prolaz, tako
 * da je fizicki nemoguce da jezik uveca ranking (vidi App\Domain\Directory\Search\PracticeSearchService,
 * koji jezik primjenjuje kao SQL WHERE prije rangiranja, ne kao faktor u relevanceScore()).
 */
final class LanguageFilter
{
    public function locationSpeaks(Location $location, string $languageCode): bool
    {
        return $location->languages
            ->contains(fn (LocationLanguage $language): bool => strcasecmp($language->language_code, $languageCode) === 0);
    }
}

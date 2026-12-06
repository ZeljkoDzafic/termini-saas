<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

use App\Enums\LanguageProficiency;
use App\Models\Location;
use App\Models\LocationLanguage;
use App\Models\Provider;
use App\Models\ProviderLanguage;
use InvalidArgumentException;

/**
 * CRUD nad jezicima usluge (ne UI locale — vidi UiLocale) na dva nivoa (LANGUAGES-I18N.md
 * "Tri nivoa jezika usluge"):
 *   - `provider_languages` — globalni profesionalni profil stomatologa, prati ga kroz sve angazmane;
 *   - `location_languages` — agregat osoblja (stomatolog + recepcija + asistent) na lokaciji.
 * Puni ISO 639-1 skup (Iso6391Languages), ne uzak UiLocale skup.
 */
final class SpokenLanguageService
{
    public function setProviderLanguage(
        Provider $provider,
        string $languageCode,
        LanguageProficiency $proficiency,
        bool $verified = false,
        ?string $evidenceObjectKey = null,
        bool $public = true,
    ): ProviderLanguage {
        $this->assertValidLanguageCode($languageCode);

        return ProviderLanguage::query()->updateOrCreate(
            ['provider_id' => $provider->id, 'language_code' => mb_strtolower($languageCode)],
            [
                'proficiency' => $proficiency->value,
                'verified' => $verified,
                'evidence_object_key' => $evidenceObjectKey,
                'public' => $public,
            ],
        );
    }

    public function removeProviderLanguage(Provider $provider, string $languageCode): void
    {
        ProviderLanguage::query()
            ->where('provider_id', $provider->id)
            ->where('language_code', mb_strtolower($languageCode))
            ->delete();
    }

    public function setLocationLanguage(Location $location, string $languageCode, bool $staffAvailable = true): LocationLanguage
    {
        $this->assertValidLanguageCode($languageCode);

        return LocationLanguage::query()->updateOrCreate(
            ['location_id' => $location->id, 'language_code' => mb_strtolower($languageCode)],
            [
                'organization_id' => $location->organization_id,
                'staff_available' => $staffAvailable,
            ],
        );
    }

    public function removeLocationLanguage(Location $location, string $languageCode): void
    {
        LocationLanguage::query()
            ->where('location_id', $location->id)
            ->where('language_code', mb_strtolower($languageCode))
            ->delete();
    }

    private function assertValidLanguageCode(string $languageCode): void
    {
        if (! Iso6391Languages::isValid($languageCode)) {
            throw new InvalidArgumentException(sprintf('"%s" nije validan ISO 639-1 kod.', $languageCode));
        }
    }
}

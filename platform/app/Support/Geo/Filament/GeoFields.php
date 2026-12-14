<?php

namespace App\Support\Geo\Filament;

use App\Support\Geo\GeoService;
use App\Support\Geo\Models\GeoCity;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * Filament 4 fields for a city that is stored as free text (`city`) plus an optional reference (`city_id`):
 *
 *   ...GeoFields::city(),                                  // searchable list + free text fallback
 *   ...GeoFields::city('city', 'city_id', 'country_code'),
 *
 * Picking a city from the list fills the text column (and country when a country column is given); typing a
 * different text clears the reference so the free text always wins.
 */
final class GeoFields
{
    /** @return array{0: Select, 1: TextInput} */
    public static function city(string $cityField = 'city', string $idField = 'city_id', ?string $countryField = 'country_code', ?string $locale = null, int $maxLength = 100): array
    {
        return [
            self::citySelect($cityField, $idField, $countryField, $locale),
            TextInput::make($cityField)
                ->label('Grad')
                ->maxLength($maxLength)
                ->live(onBlur: true)
                ->afterStateUpdated(function ($state, $get, $set) use ($idField, $locale): void {
                    $id = $get($idField);
                    if ($id && ($c = GeoCity::query()->find($id)) && $c->localizedName($locale) !== $state) {
                        $set($idField, null);
                    }
                }),
        ];
    }

    /** Only the searchable list; use it next to an existing free text city input (which stays as is). */
    public static function citySelect(string $cityField = 'city', string $idField = 'city_id', ?string $countryField = 'country_code', ?string $locale = null): Select
    {
        $svc = fn () => app(GeoService::class);

        return
            Select::make($idField)
                ->label('Grad iz liste')
                ->searchable()
                ->live()
                ->getSearchResultsUsing(function (string $search, $get) use ($svc, $countryField, $locale): array {
                    $country = $countryField ? $get($countryField) : null;

                    return collect($svc()->searchCities($search, is_string($country) && strlen($country) === 2 ? $country : null, 20, $locale))
                        ->mapWithKeys(fn (array $c) => [$c['id'] => $c['label']])->all();
                })
                ->getOptionLabelUsing(fn ($value): ?string => ($c = GeoCity::query()->with('region')->find($value)) ? $svc()->present($c, $locale)['label'] : null)
                ->afterStateUpdated(function ($state, $get, $set) use ($cityField, $countryField, $locale): void {
                    $city = $state ? GeoCity::query()->find($state) : null;
                    if ($city) {
                        $set($cityField, $city->localizedName($locale));
                        if ($countryField && ! filled($get($countryField))) {  // never overrides a country the user already chose
                            $set($countryField, $city->effectiveCountry());
                        }
                    }
                })
                ->helperText('Počnite kucati naziv (radi i bez dijakritika). Ako grada nema u listi, upišite ga ručno.');
    }
}

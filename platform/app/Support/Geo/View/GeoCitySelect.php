<?php

namespace App\Support\Geo\View;

use App\Support\Geo\GeoService;
use App\Support\Geo\Models\GeoCity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

/**
 * <x-geo-city-select name="city" country-name="country_code" city-id-name="city_id" :value="$org->city" country="BA" :city-id="$org->city_id" />
 *
 * Country select -> city autocomplete (diacritics-insensitive, as you type). If the city is not in the list the user
 * keeps typing: the text is submitted as free text and the id field stays empty. Works in plain Blade, Livewire
 * (put wire:model on the generated inputs through `wire-city`, `wire-city-id`, `wire-country`) and Filament custom views.
 */
class GeoCitySelect extends Component
{
    public Collection $countries;

    public ?string $cityLabel = null;

    public function __construct(
        public string $name = 'city',
        public string $countryName = 'country_code',
        public string $cityIdName = 'city_id',
        public ?string $value = null,
        public ?string $country = null,
        public int|string|null $cityId = null,
        public string $label = 'Grad',
        public string $countryLabel = 'Država',
        public bool $required = false,
        public bool $showCountry = true,
        public ?string $wireCity = null,
        public ?string $wireCityId = null,
        public ?string $wireCountry = null,
        public ?string $placeholder = null,
        public ?string $endpoint = null,
        public ?string $locale = null,
    ) {
        $svc = app(GeoService::class);
        $this->countries = $svc->countries();
        $this->country ??= config('geo.default_country');
        $this->endpoint ??= route('geo-data.cities', absolute: false);
        if ($this->cityId && ! $this->value) {
            $this->value = GeoCity::query()->find($this->cityId)?->localizedName($this->locale);
        }
    }

    public function render(): View
    {
        return view('geo::city-select');
    }
}

<?php

namespace App\Support\Geo;

use App\Support\Geo\Models\GeoCity;
use App\Support\Geo\Models\GeoCountry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class GeoService
{
    /**
     * Prefix search by name, alias or Cyrillic name, ignoring diacritics. Results are cached for a short time.
     *
     * @return list<array<string, mixed>>
     */
    public function searchCities(string $query, ?string $country = null, int $limit = 10, ?string $locale = null): array
    {
        $limit = max(1, min($limit, (int) config('geo.route.max_results', 20)));
        $locale = Geo::normalizeLocale($locale);
        $ttl = (int) config('geo.route.cache_seconds', 60);
        $key = 'geo:search:'.Geo::mode().':'.md5(implode('|', [GeoText::key($query), $country, $limit, $locale]));

        $compute = fn () => $this->runSearch($query, $country, $limit, $locale);

        return $ttl > 0 ? Cache::remember($key, $ttl, $compute) : $compute();
    }

    /** @return list<array<string, mixed>> */
    private function runSearch(string $query, ?string $country, int $limit, string $locale): array
    {
        $builder = GeoCity::query()->where('is_active', true)->inCountry($country);
        $trimmed = trim($query);

        if ($trimmed === '') {
            $builder->orderByRaw('coalesce(population, 0) desc');
        } else {
            $key = GeoText::key($trimmed);
            $builder->searchPrefix($trimmed)
                ->orderByRaw("case when search like ? escape '\\' then 0 else 1 end", ['|'.GeoText::like($key).'%'])
                ->orderByRaw('coalesce(population, 0) desc');
        }

        return $builder->orderBy('name')->limit($limit)->with('region')->get()
            ->map(fn (GeoCity $c) => $this->present($c, $locale))->all();
    }

    /** @return array<string, mixed> */
    public function present(GeoCity $c, ?string $locale = null): array
    {
        $region = $c->region?->localizedName($locale);
        $name = $c->localizedName($locale);

        return [
            'id' => $c->id,
            'name' => $name,
            'name_latin' => $c->name,
            'name_cyr' => $c->name_cyr,
            'country' => $c->effectiveCountry(),
            'area' => $c->area_code,
            'region' => $region,
            'label' => $region && $region !== $name ? $name.' ('.$region.')' : $name,
            'postal_code' => $c->postal_code,
            'lat' => $c->lat,
            'lon' => $c->lon,
        ];
    }

    /**
     * Countries to offer in selects. Kosovo (XK) is only listed in "separate" mode, and then Serbia no longer
     * includes Kosovo i Metohija cities.
     *
     * @return Collection<int, GeoCountry>
     */
    public function countries(): Collection
    {
        $q = GeoCountry::query()->orderBy('name_sr');
        if (Geo::mode() !== Geo::MODE_SEPARATE) {
            $q->where('separate_mode_only', false);
        }

        return $q->get();
    }

    /**
     * Exact (diacritics-insensitive) match of a free-text city name, for backfills and imports.
     * Returns the city only when exactly one candidate exists; null when unknown or ambiguous.
     */
    public function matchExact(string $name, ?string $country = null): ?GeoCity
    {
        $candidates = $this->candidates($name, $country);

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /** @return list<GeoCity> */
    public function candidates(string $name, ?string $country = null): array
    {
        $keys = GeoText::queryKeys($name);
        if ($keys === []) {
            return [];
        }
        $rows = GeoCity::query()->where('is_active', true)->inCountry($country)->searchPrefix($name)->limit(50)->get();

        return $rows->filter(function (GeoCity $c) use ($keys) {
            $own = array_merge(GeoText::queryKeys($c->name), $c->name_cyr ? GeoText::queryKeys($c->name_cyr) : []);

            return array_intersect($keys, $own) !== [];
        })->values()->all();
    }
}

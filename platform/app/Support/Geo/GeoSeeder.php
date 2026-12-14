<?php

namespace App\Support\Geo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Idempotent, chunked loader of geo.json: upserts by natural keys (country code, region code, GeoNames id).
 * Cities missing from a newer dataset are deactivated (is_active = false), never deleted, so city_id references stay valid.
 */
class GeoSeeder
{
    public const CHUNK = 500;

    /** @return array{countries:int, regions:int, cities:int, deactivated:int} */
    public function run(?string $path = null): array
    {
        $path ??= (string) config('geo.data_path');
        if (! is_file($path)) {
            throw new RuntimeException("Geo dataset not found: {$path}");
        }
        /** @var array{countries: list<array<string,mixed>>, regions: list<array<string,mixed>>, cities: list<array<string,mixed>>} $data */
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($data) {
            $countries = array_map(fn ($c) => [
                'code' => $c['code'], 'iso3' => $c['iso3'], 'name_sr' => $c['name_sr'], 'name_sr_cyrl' => $c['name_sr_cyrl'],
                'name_bs' => $c['name_bs'], 'name_hr' => $c['name_hr'], 'name_en' => $c['name_en'], 'phone_code' => $c['phone_code'],
                'currency_code' => $c['currency_code'], 'currency_name' => $c['currency_name'], 'geonames_id' => $c['geonames_id'],
                'separate_mode_only' => (bool) $c['separate_mode_only'],
            ], $data['countries']);
            foreach (array_chunk($countries, self::CHUNK) as $chunk) {
                DB::table('geo_countries')->upsert($chunk, ['code'], array_keys($chunk[0]));
            }

            // Regions in two passes: parents are referenced by id.
            $regionRows = array_map(fn ($r) => [
                'code' => $r['code'], 'country_code' => $r['country_code'], 'parent_id' => null, 'type' => $r['type'], 'name' => $r['name'],
                'name_cyr' => $r['name_cyr'], 'name_en' => $r['name_en'], 'area_code' => $r['area_code'], 'geonames_id' => $r['geonames_id'],
                'wikidata_id' => $r['wikidata_id'], 'lat' => $r['lat'], 'lon' => $r['lon'], 'population' => $r['population'],
            ], $data['regions']);
            $update = array_diff(array_keys($regionRows[0]), ['code', 'parent_id']);
            foreach (array_chunk($regionRows, self::CHUNK) as $chunk) {
                DB::table('geo_regions')->upsert($chunk, ['code'], $update);
            }
            $ids = DB::table('geo_regions')->pluck('id', 'code')->all();
            $parents = [];
            foreach ($data['regions'] as $i => $r) {
                $regionRows[$i]['parent_id'] = $r['parent_code'] ? ($ids[$r['parent_code']] ?? null) : null;
                $parents[] = $regionRows[$i];
            }
            foreach (array_chunk($parents, self::CHUNK) as $chunk) {
                DB::table('geo_regions')->upsert($chunk, ['code'], ['parent_id']);
            }

            $seen = [];
            $cityRows = [];
            foreach ($data['cities'] as $c) {
                $seen[] = $c['geonames_id'];
                $cityRows[] = [
                    'geonames_id' => $c['geonames_id'], 'country_code' => $c['country_code'],
                    'region_id' => $c['region_code'] ? ($ids[$c['region_code']] ?? null) : null, 'area_code' => $c['area_code'],
                    'name' => $c['name'], 'name_cyr' => $c['name_cyr'], 'name_en' => $c['name_en'], 'kind' => $c['kind'],
                    'postal_code' => $c['postal_code'], 'lat' => $c['lat'], 'lon' => $c['lon'], 'population' => $c['population'],
                    'aliases' => $c['aliases'] ? implode(';', $c['aliases']) : null, 'search' => '|'.$c['search'], 'is_active' => true,
                ];
            }
            $cityUpdate = array_diff(array_keys($cityRows[0]), ['geonames_id']);
            foreach (array_chunk($cityRows, self::CHUNK) as $chunk) {
                DB::table('geo_cities')->upsert($chunk, ['geonames_id'], $cityUpdate);
            }

            $deactivated = 0;
            $known = DB::table('geo_cities')->where('is_active', true)->pluck('geonames_id')->all();
            $gone = array_diff($known, $seen);
            foreach (array_chunk($gone, self::CHUNK) as $chunk) {
                $deactivated += DB::table('geo_cities')->whereIn('geonames_id', $chunk)->update(['is_active' => false]);
            }

            return ['countries' => count($countries), 'regions' => count($regionRows), 'cities' => count($cityRows), 'deactivated' => $deactivated];
        });
    }
}

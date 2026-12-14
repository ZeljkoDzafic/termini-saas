<?php

namespace Tests\Support;

use App\Support\Geo\GeoSeeder;

/** Small, hand-written geo dataset in the same shape as geo-data/data/geo.json, seeded through the real seeder. */
trait GeoFixture
{
    /** @return array<string, mixed> */
    protected function geoData(): array
    {
        $country = fn (string $code, string $sr, bool $sep = false) => [
            'code' => $code, 'iso3' => $code.'X', 'name_sr' => $sr, 'name_sr_cyrl' => null, 'name_bs' => $sr, 'name_hr' => $sr, 'name_en' => $sr,
            'phone_code' => '000', 'currency_code' => 'EUR', 'currency_name' => 'Euro', 'geonames_id' => null, 'separate_mode_only' => $sep,
        ];
        $region = fn (string $code, string $cc, ?string $parent, string $type, string $name, ?string $area = null) => [
            'code' => $code, 'country_code' => $cc, 'parent_code' => $parent, 'type' => $type, 'name' => $name, 'name_cyr' => null, 'name_en' => null,
            'area_code' => $area, 'geonames_id' => null, 'wikidata_id' => null, 'lat' => null, 'lon' => null, 'population' => null,
        ];
        $city = fn (int $gid, string $cc, ?string $region, ?string $area, string $name, ?string $cyr, array $keys, ?int $pop, string $kind = 'admin_center') => [
            'id' => $gid, 'geonames_id' => $gid, 'country_code' => $cc, 'region_code' => $region, 'area_code' => $area, 'name' => $name, 'name_cyr' => $cyr,
            'name_cyr_src' => $cyr ? 'wikidata' : null, 'name_en' => null, 'aliases' => [], 'search' => implode('|', $keys), 'kind' => $kind,
            'postal_code' => null, 'lat' => 44.0, 'lon' => 18.0, 'population' => $pop,
        ];

        return [
            'countries' => [$country('BA', 'Bosna i Hercegovina'), $country('RS', 'Srbija'), $country('HR', 'Hrvatska'), $country('XK', 'Kosovo', true)],
            'regions' => [
                $region('ba-fbih', 'BA', null, 'entity', 'Federacija Bosne i Hercegovine', 'fbih'),
                $region('ba-srp', 'BA', null, 'entity', 'Republika Srpska', 'srp'),
                $region('ba-brcko', 'BA', null, 'entity', 'Brčko distrikt', 'brcko'),
                $region('ba-k9', 'BA', 'ba-fbih', 'canton', 'Kanton Sarajevo', 'fbih'),
                $region('m-sa', 'BA', 'ba-k9', 'municipality', 'Centar Sarajevo', 'fbih'),
                $region('m-bl', 'BA', 'ba-srp', 'municipality', 'Banja Luka', 'srp'),
                $region('m-br', 'BA', 'ba-brcko', 'municipality', 'Brčko', 'brcko'),
                $region('rs-centralna', 'RS', null, 'oblast', 'Centralna Srbija', 'centralna'),
                $region('rs-kim', 'RS', null, 'oblast', 'Kosovo i Metohija', 'kim'),
            ],
            'cities' => [
                $city(1, 'BA', 'm-sa', 'fbih', 'Sarajevo', 'Сарајево', ['sarajevo'], 696731, 'capital'),
                $city(2, 'BA', 'm-bl', 'srp', 'Banja Luka', 'Бања Лука', ['banja luka', 'banjaluka'], 221106),
                $city(3, 'BA', 'm-br', 'brcko', 'Brčko', 'Брчко', ['brcko'], 83516),
                $city(4, 'RS', 'rs-centralna', 'centralna', 'Čačak', 'Чачак', ['cacak'], 117072),
                $city(5, 'RS', 'rs-kim', 'kim', 'Priština', 'Приштина', ['pristina', 'prishtina'], 550000, 'capital'),
                $city(6, 'HR', null, null, 'Đakovo', null, ['djakovo', 'dakovo'], 16875),
                $city(7, 'HR', null, null, 'Zagreb', null, ['zagreb'], 663592, 'capital'),
                $city(8, 'RS', 'rs-centralna', 'centralna', 'Vrbica', 'Врбица', ['vrbica'], 2000, 'city'),
                $city(9, 'RS', 'rs-centralna', 'centralna', 'Vrbica', 'Врбица', ['vrbica'], 3000, 'city'),
            ],
        ];
    }

    protected function seedGeoFixture(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo');
        file_put_contents($path, json_encode($this->geoData(), JSON_UNESCAPED_UNICODE));
        try {
            app(GeoSeeder::class)->run($path);
        } finally {
            @unlink($path);
        }
    }
}

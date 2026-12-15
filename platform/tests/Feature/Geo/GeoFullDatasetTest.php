<?php

namespace Tests\Feature\Geo;

use App\Support\Geo\BosniaEntity;
use App\Support\Geo\GeoService;
use App\Support\Geo\Models\GeoCity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The bundled dataset (database/data/geo/geo.json), seeded for real. */
class GeoFullDatasetTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function bundled_dataset_seeds_and_is_sane(): void
    {
        config(['geo.route.cache_seconds' => 0]);
        Cache::flush();
        $this->artisan('geo:seed')->assertSuccessful();
        $cities = DB::table('geo_cities')->count();
        $this->artisan('geo:seed')->assertSuccessful();
        $this->assertSame($cities, DB::table('geo_cities')->count(), 'second run adds nothing');
        $this->assertGreaterThan(1500, $cities);

        // every BiH municipality has an entity ancestor and every BiH city resolves to a fiscal entity
        $noEntity = DB::table('geo_cities')->where('country_code', 'BA')->whereNotIn('area_code', ['srp', 'fbih', 'brcko'])->count();
        $this->assertSame(0, $noEntity);
        $this->assertSame(0, DB::table('geo_regions')->where('country_code', 'BA')->where('type', 'municipality')->whereNull('parent_id')->count());

        $svc = app(GeoService::class);
        $this->assertSame('Čačak', $svc->searchCities('Cacak', 'RS')[0]['name_latin']);
        $this->assertSame('Приштина', GeoCity::query()->where('name', 'Priština')->first()?->name_cyr);
        $this->assertSame('ba-srp', BosniaEntity::fiscalJurisdiction($svc->searchCities('Banja Luka', 'BA')[0]['id']));
        $this->assertSame('ba-fbih', BosniaEntity::fiscalJurisdiction($svc->searchCities('Mostar', 'BA')[0]['id']));
        $this->assertSame('ba-srp', BosniaEntity::fiscalJurisdiction($svc->searchCities('Trebinje', 'BA')[0]['id']));
        $this->assertSame('Đakovo', $svc->searchCities('Dakovo', 'HR')[0]['name_latin']);

        // Kosovo i Metohija is always part of Serbia: no XK country, its cities are RS / area kim
        $this->assertSame(0, DB::table('geo_countries')->where('code', 'XK')->count());
        $this->assertSame(0, DB::table('geo_cities')->where('country_code', 'XK')->count());
        $this->assertGreaterThan(10, DB::table('geo_cities')->where('country_code', 'RS')->where('area_code', 'kim')->count());
        $this->assertContains('Priština', array_column($svc->searchCities('Pristina', 'RS'), 'name_latin'));
        $this->assertSame([], $svc->searchCities('Pristina', 'XK'));
    }
}

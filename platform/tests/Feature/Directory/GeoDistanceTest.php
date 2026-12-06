<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Domain\Directory\Search\RadiusSearch;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * docs/TESTING.md "Geo korektnost" + T802 acceptance (ADR-0008).
 */
final class GeoDistanceTest extends TestCase
{
    use DatabaseTransactions;

    private const float BANJA_LUKA_LAT = 44.7722;

    private const float BANJA_LUKA_LNG = 17.1910;

    private const float SARAJEVO_LAT = 43.8563;

    private const float SARAJEVO_LNG = 18.4131;

    protected function setUp(): void
    {
        parent::setUp();

        // DirectoryCache kljuc ne zavisi od organizacije (namjerno, ADR-0009) — bez flush()-a
        // bi rezultat iz jednog testa mogao "procuriti" u drugi test koji koristi iste
        // koordinate/filtere kroz array cache store dijeljen kroz cijeli proces.
        Cache::flush();
    }

    public function test_earth_distance_banja_luka_to_sarajevo_is_about_140_km(): void
    {
        /** @var object{km: float}|null $row */
        $row = DB::selectOne(
            'SELECT earth_distance(ll_to_earth(?, ?), ll_to_earth(?, ?)) / 1000 AS km',
            [self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, self::SARAJEVO_LAT, self::SARAJEVO_LNG],
        );
        $this->assertNotNull($row);

        $km = (float) $row->km;

        // Referentna vrijednost iz docs/TESTING.md: "Banja Luka-Sarajevo priblizno 140 km po
        // zracnoj liniji", tolerancija +-5 km.
        $this->assertEqualsWithDelta(140.0, $km, 5.0, "earth_distance je vratio {$km} km, ocekivano ~140 km.");
    }

    public function test_radius_search_within_10km_excludes_location_50km_away(): void
    {
        $organization = $this->makeOrganization();

        $near = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, 'Blizu Banja Luke');
        // Ista dužina, +0.45 stepeni geografske širine ≈ +50 km (111.2 km/stepen) — dovoljno
        // daleko van radijusa od 10 km koji test provjerava.
        $far = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT + 0.45, self::BANJA_LUKA_LNG, 'Daleko od Banja Luke');

        $query = DB::table('locations as l')->select('l.id')->where('l.id', $near->id)->orWhere('l.id', $far->id);

        // Query koristi alias `l` (DB::table('locations as l')), pa se alias MORA proslijediti —
        // inace se generise `locations.latitude` uz `FROM locations AS l`, sto PostgreSQL odbija.
        (new RadiusSearch)->apply($query, new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG), 10.0, 'l');

        $ids = $query->pluck('id');

        $this->assertTrue($ids->contains($near->id), 'Lokacija unutar 10km mora biti u rezultatu.');
        $this->assertFalse($ids->contains($far->id), 'Lokacija na ~50km ne smije biti u rezultatu radijusa od 10km.');
    }

    public function test_geo_query_uses_idx_locations_geo_index(): void
    {
        $organization = $this->makeOrganization();
        $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, 'Ordinacija');

        $query = DB::table('locations as l')
            ->select('l.id')
            ->where('l.public_listed', true)
            ->where('l.geocode_status', 'geocoded');

        // Query koristi alias `l` (DB::table('locations as l')), pa se alias MORA proslijediti —
        // inace se generise `locations.latitude` uz `FROM locations AS l`, sto PostgreSQL odbija.
        (new RadiusSearch)->apply($query, new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG), 10.0, 'l');

        // Planer moze izabrati seq scan na malom broju redova u testnoj bazi — prisiljavamo GiST
        // koriscenje da dokazemo da je upit STRUKTURNO kompatibilan sa idx_locations_geo, kako
        // docs/TESTING.md "Geo korektnost" trazi.
        DB::statement('SET enable_seqscan = off');

        try {
            $plan = DB::select('EXPLAIN '.$query->toSql(), $query->getBindings());
        } finally {
            DB::statement('SET enable_seqscan = on');
        }

        $planText = implode("\n", array_map(static function (mixed $row): string {
            $row = (array) $row;
            $first = $row === [] ? null : array_values($row)[0];

            return is_scalar($first) ? (string) $first : '';
        }, $plan));

        $this->assertStringContainsString('idx_locations_geo', $planText, "EXPLAIN izlaz ne pominje idx_locations_geo:\n{$planText}");

        $indexExists = DB::table('pg_indexes')->where('indexname', 'idx_locations_geo')->exists();
        $this->assertTrue($indexExists, 'idx_locations_geo mora postojati u bazi (db/schema.sql sekcija 12).');
    }

    public function test_location_without_geocoded_address_is_excluded_from_geo_search(): void
    {
        $organization = $this->makeOrganization();

        $geocoded = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, 'Geokodirana');
        $this->addFullDayOpeningHours($geocoded);

        $ungeocoded = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Bez geokodirane adrese',
            'city' => 'Banja Luka',
            'street' => 'Nepoznata',
            'public_listed' => true,
            'geocode_status' => 'pending',
        ]);
        $this->addFullDayOpeningHours($ungeocoded);

        $service = $this->makePracticeSearchService();
        $page = $service->search(new PracticeSearchQuery(
            coordinates: new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG),
            radiusKm: 20,
        ));

        $ids = array_map(static fn ($r) => $r->locationId, $page->items);

        $this->assertContains($geocoded->id, $ids);
        $this->assertNotContains($ungeocoded->id, $ids);
    }

    public function test_location_without_opening_hours_is_excluded_from_geo_search(): void
    {
        $organization = $this->makeOrganization();

        $withHours = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, 'Sa radnim vremenom');
        $this->addFullDayOpeningHours($withHours);

        $withoutHours = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT + 0.01, self::BANJA_LUKA_LNG, 'Bez radnog vremena');
        // Namjerno BEZ location_opening_hours reda.

        $service = $this->makePracticeSearchService();
        $page = $service->search(new PracticeSearchQuery(
            coordinates: new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG),
            radiusKm: 20,
        ));

        $ids = array_map(static fn ($r) => $r->locationId, $page->items);

        $this->assertContains($withHours->id, $ids);
        $this->assertNotContains($withoutHours->id, $ids);
    }

    public function test_city_search_without_coordinates_returns_null_distance_not_zero(): void
    {
        $organization = $this->makeOrganization();

        $location = $this->makeGeocodedLocation($organization, self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG, 'Ordinacija Banja Luka', 'Banja Luka');
        $this->addFullDayOpeningHours($location);

        $service = $this->makePracticeSearchService();
        $page = $service->search(new PracticeSearchQuery(city: 'Banja Luka'));

        $this->assertNotEmpty($page->items);

        foreach ($page->items as $result) {
            $this->assertNull($result->distanceKm, 'Pretraga po gradu bez koordinata mora vratiti distanceKm === null, nikad 0.');
        }
    }

    private function makePracticeSearchService(): PracticeSearchService
    {
        return new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija '.Str::random(8).' d.o.o.',
            'public_name' => 'Ordinacija '.Str::random(8),
            'country_code' => 'BA',
        ]);
    }

    private function makeGeocodedLocation(Organization $organization, float $lat, float $lng, string $name, ?string $city = null): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'city' => $city ?? 'Test',
            'street' => 'Test ulica 1',
            'timezone' => 'Europe/Sarajevo',
            'latitude' => $lat,
            'longitude' => $lng,
            'geocode_status' => 'geocoded',
            'geocoded_at' => now(),
            'public_listed' => true,
        ]);
    }

    private function addFullDayOpeningHours(Location $location): void
    {
        for ($weekday = 0; $weekday <= 6; $weekday++) {
            LocationOpeningHour::create([
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'weekday' => $weekday,
                'opens_at' => '00:00:00',
                'closes_at' => '23:59:00',
            ]);
        }
    }
}

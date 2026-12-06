<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Geocoding\GeocodeResult;
use App\Domain\Directory\Geocoding\GeocodingService;
use App\Domain\Directory\Geocoding\ManualPinCorrection;
use App\Domain\Directory\Geocoding\NullGeocoder;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Enums\GeocodeStatus;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T801 — `geocode_status` workflow (spec.md US-10, FR-016, DIRECTORY-GEO.md "Geokodiranje javnih
 * adresa"). Svi testovi koriste NullGeocoder — NIKAD stvarni HTTP poziv (NominatimGeocoder se u
 * testovima ne instancira, vidi komentar u tom fajlu).
 *
 * Acceptance koji ovaj test dokazuje:
 *  1. izmjena javne adrese resetuje `geocode_status` na `pending` (hook u Location::booted());
 *  2. uspješan geokoding postavlja `geocoded` i `geocoded_at`;
 *  3. lokacija bez unesene adrese se ne geokodira i ne prikazuje u geo pretrazi;
 *  4. `manual` status dozvoljava ručnu korekciju pina i preživljava i re-geokodiranje i izmjenu
 *     adrese.
 */
final class LocationGeocodingTest extends TestCase
{
    use DatabaseTransactions;

    private const float BANJA_LUKA_LAT = 44.7722;

    private const float BANJA_LUKA_LNG = 17.1910;

    protected function setUp(): void
    {
        parent::setUp();

        // DirectoryCache ključ ne zavisi od organizacije (ADR-0009) — isti razlog kao u
        // GeoDistanceTest: bez flush()-a bi rezultat pretrage iz jednog testa mogao "procuriti"
        // u drugi kroz array cache store dijeljen kroz cijeli proces.
        Cache::flush();
    }

    public function test_public_address_change_resets_geocode_status_to_pending(): void
    {
        $location = $this->makeGeocodedLocation();

        $location->update(['street' => 'Nova ulica 5']);

        $this->assertSame(
            GeocodeStatus::Pending,
            $location->refresh()->geocode_status,
            'Izmjena ulice mora resetovati geocode_status na pending (T801 acceptance).',
        );
    }

    public function test_non_address_change_does_not_reset_geocode_status(): void
    {
        $location = $this->makeGeocodedLocation();

        $location->update(['name' => 'Preimenovana ordinacija']);

        $this->assertSame(
            GeocodeStatus::Geocoded,
            $location->refresh()->geocode_status,
            'Izmjena polja koje NIJE dio javne adrese ne smije dirati geocode_status.',
        );
    }

    public function test_successful_geocoding_sets_geocoded_status_and_geocoded_at(): void
    {
        $location = $this->makePendingLocation();
        $this->assertNull($location->geocoded_at);

        $service = new GeocodingService(new NullGeocoder(
            new GeocodeResult(latitude: self::BANJA_LUKA_LAT, longitude: self::BANJA_LUKA_LNG),
        ));
        $service->geocode($location);

        $location->refresh();
        $this->assertSame(GeocodeStatus::Geocoded, $location->geocode_status);
        $this->assertNotNull($location->geocoded_at, 'Uspješan geokoding mora postaviti geocoded_at.');
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LAT, (float) $location->latitude, 0.000001);
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LNG, (float) $location->longitude, 0.000001);
    }

    public function test_failed_geocoding_sets_failed_status(): void
    {
        $location = $this->makePendingLocation();

        // NullGeocoder bez fiksnog rezultata simulira "geokoder nije prepoznao adresu".
        (new GeocodingService(new NullGeocoder))->geocode($location);

        $this->assertSame(GeocodeStatus::Failed, $location->refresh()->geocode_status);
    }

    public function test_location_without_address_is_not_geocoded(): void
    {
        $location = Location::create([
            'organization_id' => $this->makeOrganization()->id,
            'name' => 'Bez adrese',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
            'geocode_status' => GeocodeStatus::Pending,
        ]);

        // Geokoder NAMJERNO ima uspješan fiksni rezultat — da servis uopšte pozove geokoder i
        // upiše rezultat, test bi pukao. Ovim dokazujemo da se lokacija bez adrese ne geokodira.
        $service = new GeocodingService(new NullGeocoder(
            new GeocodeResult(latitude: self::BANJA_LUKA_LAT, longitude: self::BANJA_LUKA_LNG),
        ));
        $service->geocode($location);

        $location->refresh();
        $this->assertSame(GeocodeStatus::Pending, $location->geocode_status);
        $this->assertNull($location->latitude);
        $this->assertNull($location->geocoded_at);
    }

    public function test_location_without_address_is_excluded_from_geo_search(): void
    {
        $organization = $this->makeOrganization();

        $geocoded = $this->makeGeocodedLocation($organization);
        $this->addFullDayOpeningHours($geocoded);

        $withoutAddress = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Bez adrese',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
            'geocode_status' => GeocodeStatus::Pending,
        ]);
        $this->addFullDayOpeningHours($withoutAddress);

        $service = new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache);
        $page = $service->search(new PracticeSearchQuery(
            coordinates: new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG),
            radiusKm: 20,
        ));

        $ids = array_map(static fn ($result) => $result->locationId, $page->items);

        $this->assertContains($geocoded->id, $ids);
        $this->assertNotContains(
            $withoutAddress->id,
            $ids,
            'Lokacija bez unesene adrese ne smije biti u geo pretrazi bez obzira na status.',
        );
    }

    public function test_manual_pin_correction_sets_manual_status_and_coordinates(): void
    {
        $location = $this->makePendingLocation();

        (new ManualPinCorrection)->apply($location, new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG));

        $location->refresh();
        $this->assertSame(GeocodeStatus::Manual, $location->geocode_status);
        $this->assertNotNull($location->geocoded_at);
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LAT, (float) $location->latitude, 0.000001);
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LNG, (float) $location->longitude, 0.000001);
    }

    public function test_manual_status_is_not_overwritten_by_automatic_geocoding(): void
    {
        $location = $this->makePendingLocation();
        (new ManualPinCorrection)->apply($location, new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG));

        // Automatsko geokodiranje sa DRUGAČIJIM koordinatama ne smije prepisati ručni pin.
        $service = new GeocodingService(new NullGeocoder(new GeocodeResult(latitude: 43.8563, longitude: 18.4131)));
        $service->geocode($location->refresh());

        $location->refresh();
        $this->assertSame(GeocodeStatus::Manual, $location->geocode_status);
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LAT, (float) $location->latitude, 0.000001);
        $this->assertEqualsWithDelta(self::BANJA_LUKA_LNG, (float) $location->longitude, 0.000001);
    }

    public function test_manual_status_survives_public_address_change(): void
    {
        $location = $this->makePendingLocation();
        (new ManualPinCorrection)->apply($location, new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG));

        $location->refresh()->update(['street' => 'Sasvim nova ulica 12']);

        // Isto pravilo kao GeocodingService::markAddressChanged(): ručno korigovan pin
        // preživljava izmjenu adrese (DIRECTORY-GEO.md) — status ostaje manual, ne pending.
        $this->assertSame(GeocodeStatus::Manual, $location->refresh()->geocode_status);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija '.Str::random(8).' d.o.o.',
            'public_name' => 'Ordinacija '.Str::random(8),
            'country_code' => 'BA',
        ]);
    }

    private function makePendingLocation(?Organization $organization = null): Location
    {
        return Location::create([
            'organization_id' => ($organization ?? $this->makeOrganization())->id,
            'name' => 'Ordinacija Banja Luka',
            'street' => 'Kralja Petra I 1',
            'city' => 'Banja Luka',
            'postal_code' => '78000',
            'country_code' => 'BA',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
            'geocode_status' => GeocodeStatus::Pending,
        ]);
    }

    private function makeGeocodedLocation(?Organization $organization = null): Location
    {
        return Location::create([
            'organization_id' => ($organization ?? $this->makeOrganization())->id,
            'name' => 'Geokodirana ordinacija',
            'street' => 'Kralja Petra I 1',
            'city' => 'Banja Luka',
            'postal_code' => '78000',
            'country_code' => 'BA',
            'timezone' => 'Europe/Sarajevo',
            'latitude' => self::BANJA_LUKA_LAT,
            'longitude' => self::BANJA_LUKA_LNG,
            'geocode_status' => GeocodeStatus::Geocoded,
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

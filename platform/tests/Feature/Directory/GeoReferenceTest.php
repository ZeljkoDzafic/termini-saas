<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Geo\CityLookup;
use App\Domain\Directory\Geo\SubdivisionCatalog;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchResult;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Models\City;
use App\Models\Country;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\GeoReferenceSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Geo šifarnik (`countries`/`cities`, migracija 0001_01_01_000016 grupa 5,
 * Database\Seeders\GeoReferenceSeeder, App\Domain\Directory\Geo\CityLookup).
 *
 * Najvažniji test u fajlu je test_city_outside_the_codebook_yields_no_suggestions_but_stays_enterable:
 * on dokazuje PRODUKTNI ZAHTJEV da je šifarnik predlog i osnova filtera, a nikad ograničenje —
 * "na kraju to u suštini mora moći biti bilo koji grad, bilo koja država". Ostali testovi štite
 * kvalitet samog šifarnika (entiteti BiH, transliteracija, koordinate).
 *
 * Tenant-isolation test se ovdje NE traži i namjerno ga nema: `countries` i `cities` su globalne
 * referentne tabele bez `organization_id` (isti status kao `public_holidays`), nisu pod RLS-om i
 * ne sadrže ni jedan tenant ni pacijentski podatak (AGENTS.md "Obavezni checklist" — pravilo važi
 * za tenant-scoped tabele).
 */
final class GeoReferenceTest extends TestCase
{
    use DatabaseTransactions;

    /** ISO 3166-2:BA — jedini dopušteni entitetski kodovi za gradove BiH. */
    private const array BOSNIA_SUBDIVISIONS = ['BA-BIH', 'BA-SRP', 'BA-BRC'];

    /**
     * Granice regiona (Balkan + srednja Evropa). Namjerno grube — svrha nije geodetska tačnost
     * nego hvatanje ZAMIJENJENIH lat/lng vrijednosti, koje su najčešća greška u geo šifarnicima
     * (Sarajevo 18.41/43.86 umjesto 43.86/18.41 bi ispalo iz obje granice).
     */
    private const float MIN_LATITUDE = 40.0;

    private const float MAX_LATITUDE = 48.0;

    private const float MIN_LONGITUDE = 12.0;

    private const float MAX_LONGITUDE = 23.0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_seeder_inserts_countries_and_cities_and_is_idempotent(): void
    {
        $this->seedGeoReference();

        $countriesAfterFirstRun = Country::query()->count();
        $citiesAfterFirstRun = City::query()->count();

        // Fokus tržište (BA, RS, HR, ME, MK, SI) + susjedi (AT, DE, IT, HU).
        $this->assertGreaterThanOrEqual(10, $countriesAfterFirstRun);
        $this->assertGreaterThanOrEqual(60, $citiesAfterFirstRun);

        foreach (['BA', 'RS', 'HR', 'ME', 'MK', 'SI', 'AT', 'DE', 'IT', 'HU'] as $code) {
            $this->assertNotNull(
                Country::query()->find($code),
                "Država {$code} mora biti u šifarniku.",
            );
        }

        // Idempotencija: `updateOrCreate` po UNIQUE ključu (countries.code, cities.country_code+name)
        // znači da ponovno pokretanje osvježava atribute, nikad ne duplira redove.
        $this->seedGeoReference();

        $this->assertSame($countriesAfterFirstRun, Country::query()->count());
        $this->assertSame($citiesAfterFirstRun, City::query()->count());
    }

    public function test_kosovo_is_not_offered_in_the_country_picker(): void
    {
        // Proizvodna odluka vlasnika (2026-08-17): Kosovo se ne nudi u biraču države jer Srbija i
        // BiH — dva primarna tržišta — ne priznaju nezavisnost. Test postoji da se stavka ne bi
        // vratila nečujno, npr. kroz "osvježavanje šifarnika" iz vanjskog izvora.
        //
        // Traži se ODSUSTVO IZ PONUDE, ne odsustvo reda: `deaktivirajIzbacene()` gasi zatečeni
        // red umjesto da ga briše (lokacije nemaju FK na `countries`), pa je i ugašen red
        // ispravan ishod — dokle god ne stiže do korisnika.
        $this->seedGeoReference();

        $kosovo = Country::query()->find('XK');

        if ($kosovo !== null) {
            $this->assertFalse($kosovo->active, 'Kosovo smije ostati u tabeli samo kao ugašen red.');
        }

        $ponudjene = array_column(app(CityLookup::class)->countries(), 'code');

        $this->assertNotContains('XK', $ponudjene);
    }

    public function test_every_bosnian_city_has_a_valid_entity_subdivision_code(): void
    {
        $this->seedGeoReference();

        $bosnianCities = City::query()->where('country_code', 'BA')->get();

        $this->assertGreaterThanOrEqual(16, $bosnianCities->count());

        foreach ($bosnianCities as $city) {
            // Bez entiteta lokacija u BiH nema fiskalnu jurisdikciju (migracija 000016 grupa 4) ni
            // ispravne praznike (PublicHolidayResolver) — NULL je ovdje tiha rupa, ne "nepoznato".
            $this->assertContains(
                $city->subdivision_code,
                self::BOSNIA_SUBDIVISIONS,
                "Grad {$city->name} ima nevalidan subdivision_code: ".var_export($city->subdivision_code, true),
            );
        }

        // Sva tri koda moraju biti stvarno zastupljena — inače test prolazi i kad je cijela BiH
        // pogrešno smještena u jedan entitet.
        foreach (self::BOSNIA_SUBDIVISIONS as $subdivision) {
            $this->assertTrue(
                City::query()->where('country_code', 'BA')->where('subdivision_code', $subdivision)->exists(),
                "Nijedan grad nije mapiran na {$subdivision}.",
            );
        }
    }

    public function test_search_finds_the_same_city_in_latin_cyrillic_and_lowercase(): void
    {
        $this->seedGeoReference();

        $lookup = new CityLookup;

        $latinId = $this->firstMatchId($lookup, 'Banja Luka');
        $cyrillicId = $this->firstMatchId($lookup, 'Бања Лука');
        $lowercaseId = $this->firstMatchId($lookup, 'banja luka');

        $this->assertNotNull($latinId);
        $this->assertNotNull($cyrillicId, 'Ćirilični upit mora naći grad (FR-011, transliteracija u oba smjera).');
        $this->assertNotNull($lowercaseId);

        $this->assertSame($latinId, $cyrillicId);
        $this->assertSame($latinId, $lowercaseId);

        $city = $lookup->matchExact('Banja Luka');

        // assertNotNull iznad je vec suzio tip na City — `?->` bi odavde nadalje bio mrtav kod i
        // (gore) sakrio bi nenamjeran null kao "prosla asertacija".
        $this->assertNotNull($city);
        $this->assertSame($latinId, $city->id);
        $this->assertSame('Banja Luka', $city->name);
        $this->assertSame('banja luka', $city->name_ascii);
        $this->assertSame('Бања Лука', $city?->name_localized['sr'] ?? null);

        // matchExact mora biti neosjetljiv na pismo, dijakritiku i razmake — formu zanima "je li
        // ovo isti pojam", ne "je li isti string".
        $this->assertSame($latinId, $lookup->matchExact('БАЊА ЛУКА')?->id);
        $this->assertSame($latinId, $lookup->matchExact('  banja luka  ')?->id);

        // Isti kanonski ključ i za dijakritiku na drugom gradu.
        $bihacId = $this->firstMatchId($lookup, 'Bihać');

        $this->assertNotNull($bihacId);
        $this->assertSame($bihacId, $this->firstMatchId($lookup, 'bihac'));
        $this->assertSame($bihacId, $this->firstMatchId($lookup, 'Бихаћ'));
    }

    /**
     * Prvi (najrelevantniji) rezultat pretrage ili `null` ako ga nema. Namjerno preko `=== []`
     * provjere, ne direktnog `[0]` — nepostojeći grad je legitiman ishod, ne greška.
     */
    private function firstMatchId(CityLookup $lookup, string $term): ?string
    {
        $results = $lookup->search($term);

        return $results === [] ? null : $results[0]->id;
    }

    /**
     * PRODUKTNI ZAHTJEV, ne tehnički detalj: šifarnik je predlog i osnova filtera, nikad
     * ograničenje. Grad koji nije u šifarniku daje prazan predlog BEZ izuzetka, a lokacija sa tim
     * gradom se i dalje snima i i dalje je pronalazi javna pretraga direktorijuma.
     */
    public function test_city_outside_the_codebook_yields_no_suggestions_but_stays_enterable(): void
    {
        $this->seedGeoReference();

        $freeformCity = 'Kotor Varoš';
        $lookup = new CityLookup;

        // (a) Prazan rezultat, bez izuzetka — pozivalac tada koristi slobodan unos.
        $this->assertSame([], $lookup->search($freeformCity));
        $this->assertSame([], $lookup->suggestNames($freeformCity));
        $this->assertNull($lookup->matchExact($freeformCity));
        // Ni država izvan šifarnika ne puca — samo nema šta predložiti.
        $this->assertSame([], $lookup->search('Bristol', 'GB'));

        // (b) Slobodan unos i dalje prolazi kroz cijeli lanac: upis lokacije...
        $organization = $this->makeOrganization();
        $location = $this->makePublicLocation($organization, $freeformCity);

        // Ponovno čitanje MORA biti unutar TenantContext-a — BelongsToTenant global scope baca
        // MissingTenantContextException umjesto da tiho vrati redove svih ordinacija (Ustav §3).
        $reloaded = app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ?Location => Location::query()->find($location->id),
        );

        $this->assertNotNull($reloaded);
        $this->assertSame($freeformCity, $reloaded->city);
        $this->assertSame('BA-SRP', $reloaded->subdivision_code);

        // ...i javni filter direktorijuma po tom istom slobodnom tekstu.
        $page = app(PracticeSearchService::class)->search(new PracticeSearchQuery(city: $freeformCity));

        $this->assertSame(
            [$location->id],
            array_map(static fn (PracticeSearchResult $result): string => $result->locationId, $page->items),
        );

        // (c) Ni šifarnik poddjela nije ograničenje: za državu bez modelovanih poddjela lista je
        // prazna (polje se sakrije), a kod van šifarnika preživi mapiranje u opcije umjesto da ga
        // Filament Select tiho obriše pri snimanju.
        $this->assertArrayHasKey('BA-BIH', SubdivisionCatalog::optionsFor('ba'));
        $this->assertSame([], SubdivisionCatalog::optionsFor('DE'));
        $this->assertArrayHasKey(
            'XX-YYY',
            SubdivisionCatalog::withStoredValue(SubdivisionCatalog::optionsFor('DE'), 'XX-YYY'),
        );
    }

    public function test_primary_market_countries_come_first(): void
    {
        $this->seedGeoReference();

        $countries = (new CityLookup)->countries();

        $this->assertNotEmpty($countries);

        $seenNonPrimaryMarket = false;

        foreach ($countries as $country) {
            if (! $country->primary_market) {
                $seenNonPrimaryMarket = true;

                continue;
            }

            $this->assertFalse(
                $seenNonPrimaryMarket,
                "Država {$country->code} ima primary_market=true ali stoji poslije države koja ga nema.",
            );
        }

        $this->assertTrue($seenNonPrimaryMarket, 'Šifarnik mora sadržati i države van fokus tržišta (dijaspora).');

        // Isti redoslijed mora preživjeti i mapiranje u Select opcije (PHP asocijativni niz čuva
        // redoslijed umetanja) — inače bi UI prikazao pogrešan poredak.
        $firstOptionCode = array_key_first((new CityLookup)->countryOptions('bs'));

        $this->assertNotNull($firstOptionCode);
        $this->assertTrue(Country::query()->where('code', $firstOptionCode)->firstOrFail()->primary_market);
    }

    public function test_all_city_coordinates_are_inside_the_regional_bounding_box(): void
    {
        $this->seedGeoReference();

        $cities = City::query()->get();

        $this->assertNotEmpty($cities);

        foreach ($cities as $city) {
            $this->assertNotNull($city->latitude, "Grad {$city->name} nema latitude.");
            $this->assertNotNull($city->longitude, "Grad {$city->name} nema longitude.");

            $latitude = (float) $city->latitude;
            $longitude = (float) $city->longitude;

            $this->assertGreaterThanOrEqual(self::MIN_LATITUDE, $latitude, "Grad {$city->name}: latitude van regiona (zamijenjeni lat/lng?).");
            $this->assertLessThanOrEqual(self::MAX_LATITUDE, $latitude, "Grad {$city->name}: latitude van regiona (zamijenjeni lat/lng?).");
            $this->assertGreaterThanOrEqual(self::MIN_LONGITUDE, $longitude, "Grad {$city->name}: longitude van regiona (zamijenjeni lat/lng?).");
            $this->assertLessThanOrEqual(self::MAX_LONGITUDE, $longitude, "Grad {$city->name}: longitude van regiona (zamijenjeni lat/lng?).");
        }
    }

    private function seedGeoReference(): void
    {
        $this->artisanCommand('db:seed', ['--class' => GeoReferenceSeeder::class])
            ->assertSuccessful()
            ->run();
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
            'subdivision_code' => 'BA-SRP',
        ]);
    }

    /**
     * Isti fixture obrazac kao Tests\Feature\Public\PracticeDirectoryPageTest: bez radnog vremena
     * lokacija legitimno ne ulazi u javnu geo pretragu (T1001), što nema veze sa slobodnim unosom
     * grada koji ovaj test dokazuje.
     */
    private function makePublicLocation(Organization $organization, string $city): Location
    {
        return app(TenantContext::class)->runFor($organization->id, function () use ($organization, $city): Location {
            $location = Location::create([
                'organization_id' => $organization->id,
                'name' => 'Ordinacija '.Str::random(6),
                'timezone' => 'Europe/Sarajevo',
                'city' => $city,
                'country_code' => 'BA',
                'subdivision_code' => 'BA-SRP',
                'public_listed' => true,
                'public_slug' => 'ordinacija-'.Str::random(8),
            ]);

            for ($weekday = 0; $weekday <= 6; $weekday++) {
                LocationOpeningHour::create([
                    'organization_id' => $organization->id,
                    'location_id' => $location->id,
                    'weekday' => $weekday,
                    'opens_at' => '08:00:00',
                    'closes_at' => '16:00:00',
                ]);
            }

            return $location;
        });
    }
}

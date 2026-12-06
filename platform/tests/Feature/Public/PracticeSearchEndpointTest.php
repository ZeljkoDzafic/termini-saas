<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * T803 (tasks.md, `contracts/openapi.yaml` "/public/practices", `docs/agents/RECIPES.md`
 * "Recept: novi javni endpoint"): dokazuje da je javna pretraga direktorijuma dostupna bez
 * naloga i bez GPS dozvole, da rucni unos grada radi kao ravnopravna alternativa, i da odgovor
 * nikad ne otkriva nista van `locations`/`location_opening_hours`/`location_languages` javnih
 * kolona (nista iz `organization_patient_records` ni druge RLS-zasticene tabele).
 *
 * Ruta je registrovana centralno u `routes/api.php` (`require __DIR__.'/public/practices.php'`).
 */
final class PracticeSearchEndpointTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_endpoint_works_fully_anonymously_with_no_auth_headers_at_all(): void
    {
        $organization = $this->makeOrganization();
        $this->makePublicLocation($organization, city: 'Banja Luka');

        // Namjerno NIKAKAV header (ni Authorization, ni X-Organization-Id, ni X-Test-User-Id) —
        // javna pretraga mora raditi potpuno anonimno (spec.md US-10).
        $response = $this->getJson('/public/practices?city=Banja+Luka');

        $response->assertOk();
        $response->assertJsonStructure(['items', 'pagination' => ['page', 'per_page', 'total_items', 'total_pages']]);
    }

    public function test_manual_city_entry_works_without_any_gps_coordinates(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makePublicLocation($organization, city: 'Mostar');

        // Nema lat/lng u upitu uopste — grad je obavezna alternativa geolokaciji, ne fallback
        // drugog reda (DIRECTORY-GEO.md "Pristupacnost").
        $response = $this->getJson('/public/practices?city=Mostar');

        $response->assertOk();
        $ids = collect($this->items($response))->pluck('location_id')->all();
        $this->assertContains($location->id, $ids);

        $item = collect($this->items($response))->firstWhere('location_id', $location->id);
        $this->assertIsArray($item);
        $this->assertNull($item['distance_km'], 'distance_km mora biti null kad pretraga ide po gradu bez koordinata.');
    }

    public function test_response_contains_only_public_listed_locations_and_no_clinical_fields(): void
    {
        $organization = $this->makeOrganization();
        $visible = $this->makePublicLocation($organization, city: 'Sarajevo');
        $hidden = $this->makePublicLocation($organization, city: 'Sarajevo', publicListed: false);

        $response = $this->getJson('/public/practices?city=Sarajevo');

        $response->assertOk();
        $ids = collect($this->items($response))->pluck('location_id')->all();

        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($hidden->id, $ids, 'Lokacija sa public_listed=false se nikad ne smije vratiti u javnoj pretrazi.');

        // Struktura svake stavke smije sadrzavati SAMO javna, ne-klinicka polja iz
        // openapi.yaml PracticeSearchItem — nista sto lici na kliniku/pacijenta.
        $item = collect($this->items($response))->firstWhere('location_id', $visible->id);
        $this->assertIsArray($item);
        $this->assertEqualsCanonicalizing(
            [
                'organization_id', 'location_id', 'public_slug', 'name', 'city', 'distance_km',
                'open_now', 'languages', 'emergency_capable', 'accepting_new_patients', 'rating',
                'review_count', 'sponsored', 'next_available_slot',
            ],
            array_keys($item),
        );
    }

    public function test_practice_search_service_source_never_references_clinical_or_patient_record_tables(): void
    {
        // Staticka provjera iznad HTTP sloja (dopunjuje acceptance iz T803): servisni kod koji
        // kontroler poziva ne smije nigdje STVARNO dodirivati organization_patient_records ni
        // bilo koju klinicku tabelu (docs/agents/RECIPES.md "Recept: novi javni endpoint", tacka
        // 5). Komentari/docblokovi se namjerno uklanjaju prije provjere jer PracticeSearchService
        // u svom docblocku EKSPLICITNO NABRAJA te tabele kao dokaz da ih NE dodiruje ("nijedna
        // klinicka tabela... se NIGDJE ne referencira") — bez ovoga bi test lazno pao na
        // sopstvenu dokumentaciju.
        $source = $this->stripComments((string) file_get_contents(app_path('Domain/Directory/Search/PracticeSearchService.php')));
        $controllerSource = $this->stripComments((string) file_get_contents(app_path('Http/Controllers/Public/PracticeSearchController.php')));

        $forbidden = [
            'organization_patient_records', 'encounters', 'clinical_notes', 'conditions',
            'observations', 'medications', 'procedures', 'tooth_events', 'treatment_plans',
            'allergies', 'triage_assessments',
        ];

        foreach ($forbidden as $table) {
            $this->assertStringNotContainsString($table, $source, "PracticeSearchService (van komentara) ne smije referencirati tabelu \"{$table}\".");
            $this->assertStringNotContainsString($table, $controllerSource, "PracticeSearchController (van komentara) ne smije referencirati tabelu \"{$table}\".");
        }
    }

    private function stripComments(string $phpSource): string
    {
        $withoutBlockComments = preg_replace('#/\*.*?\*/#s', '', $phpSource) ?? $phpSource;

        return preg_replace('#//.*$#m', '', $withoutBlockComments) ?? $withoutBlockComments;
    }

    public function test_out_of_contract_query_parameter_is_safely_ignored_not_a_500(): void
    {
        $organization = $this->makeOrganization();
        $this->makePublicLocation($organization, city: 'Tuzla');

        // "patient_ssn" ne postoji u openapi ugovoru — odluka ovog endpointa je da se
        // nedokumentovani parametri tiho ignorisu (Request::validate() vraca samo navedene
        // kljuceve), nikad da procure do SQL sloja ili izazovu 500.
        $response = $this->getJson('/public/practices?city=Tuzla&patient_ssn=1234567890');

        $response->assertOk();
    }

    public function test_missing_both_city_and_coordinates_returns_422_not_500(): void
    {
        $response = $this->getJson('/public/practices');

        $response->assertStatus(422);
    }

    public function test_invalid_language_code_returns_422_not_500(): void
    {
        $response = $this->getJson('/public/practices?city=Zenica&lang=not-a-real-code');

        $response->assertStatus(422);
    }

    public function test_search_works_with_gps_coordinates_and_returns_distance(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makePublicLocation(
            $organization,
            city: 'Banja Luka',
            latitude: 44.7722,
            longitude: 17.1910,
        );

        // Namjerno malo pomjerena tacka pretrage (ne identicna adresi lokacije) da distance_km
        // bude vidljivo veci od nule — distanca tacno 0.0 se u JSON-u serializuje kao "0" i
        // json_decode je vraca kao int, sto bi test asertacije numerickog tipa ucinilo krhkim.
        $response = $this->getJson('/public/practices?lat=44.8000&lng=17.2200&radius_km=50');

        $response->assertOk();
        $item = collect($this->items($response))->firstWhere('location_id', $location->id);
        $this->assertIsArray($item);
        $this->assertIsNumeric($item['distance_km']);
        $this->assertGreaterThan(0, $item['distance_km']);
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<array<string, mixed>>
     */
    private function items(TestResponse $response): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = $response->json('items');

        return $items;
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija Javna Pretraga '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Javna Pretraga',
            'country_code' => 'BA',
        ]);
    }

    private function makePublicLocation(
        Organization $organization,
        string $city,
        bool $publicListed = true,
        ?float $latitude = null,
        ?float $longitude = null,
    ): Location {
        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija '.Str::random(6),
            'city' => $city,
            'timezone' => 'Europe/Sarajevo',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'geocode_status' => $latitude !== null ? 'geocoded' : 'manual',
            'public_listed' => $publicListed,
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
    }
}

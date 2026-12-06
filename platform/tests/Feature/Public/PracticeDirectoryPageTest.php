<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Livewire\Public\PracticeDirectory;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\GeoReferenceSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Javna Livewire stranica za pretragu direktorijuma (routes/web.php "/ordinacije",
 * App\Livewire\Public\PracticeDirectory). Poziva isti App\Domain\Directory\Search\
 * PracticeSearchService kao Tests\Feature\Public\PracticeSearchEndpointTest (JSON API) — ovaj
 * test dokazuje da HTML/Livewire put ima isto ponašanje (grad bez GPS-a, public_listed gate),
 * ne duplira dokaz da je sam servis ispravan.
 */
final class PracticeDirectoryPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_directory_page_is_reachable_anonymously(): void
    {
        $response = $this->get('/ordinacije');

        $response->assertOk();
    }

    public function test_before_any_search_shows_city_picker_grouped_by_country(): void
    {
        $this->seed(GeoReferenceSeeder::class);
        $organization = $this->makeOrganization();
        $this->makePublicLocation($organization, city: 'Mostar', publicListed: true);
        Cache::flush();

        $page = Livewire::test(PracticeDirectory::class);
        $page->assertSee(__('ui.directory_choose_city'));
        $page->assertSeeHtml('<optgroup');
        $page->assertSee('Mostar');
        $page->assertSee(__('ui.directory_cities_heading'));
        $page->call('chooseCity', 'Mostar');
        $page->assertSet('city', 'Mostar');
    }

    public function test_manual_city_entry_finds_a_published_location_and_hides_unpublished_one(): void
    {
        $organization = $this->makeOrganization();
        $visible = $this->makePublicLocation($organization, city: 'Mostar', publicListed: true);
        $hidden = $this->makePublicLocation($organization, city: 'Mostar', publicListed: false);

        $component = Livewire::test(PracticeDirectory::class)->set('city', 'Mostar');

        $component->assertSee($visible->name);
        $component->assertDontSee($hidden->name);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makePublicLocation(Organization $organization, string $city, bool $publicListed): Location
    {
        $location = app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Location => Location::create([
                'organization_id' => $organization->id,
                'name' => 'Ordinacija '.Str::random(6),
                'timezone' => 'Europe/Sarajevo',
                'city' => $city,
                'public_listed' => $publicListed,
                'public_slug' => 'ordinacija-'.Str::random(8),
            ]),
        );

        // T1001: lokacija bez definisanog radnog vremena ne ulazi u javnu geo pretragu (isti
        // fixture obrazac kao PracticeSearchEndpointTest::makePublicLocation) — bez ovoga
        // PracticeSearchService legitimno ne vraca lokaciju, sto nema veze sa public_listed gate-om
        // koji ovaj test zapravo provjerava.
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

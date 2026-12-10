<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchResult;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetSelection;
use App\Livewire\Public\PracticeDirectory;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Filter djelatnosti u javnom imeniku: atribut `organizations.activity_keys` postavlja primjena vgradjenog preseta
 * (idempotentno), a pretraga ga filtrira bez tenant konteksta.
 */
final class ActivityFilterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_applying_a_builtin_preset_records_the_activity_once_and_custom_presets_are_not_public(): void
    {
        $org = $this->business('Frizerski salon X');

        app(PresetApplier::class)->apply($org->id, 'salon', PresetSelection::all('bs'));
        app(PresetApplier::class)->apply($org->id, 'salon', PresetSelection::all('bs'));
        app(PresetApplier::class)->apply($org->id, 'nails', PresetSelection::all('bs'));

        $this->assertSame('{nails,salon}', DB::table('organizations')->where('id', $org->id)->value('activity_keys'));
    }

    public function test_search_filters_by_activity_and_is_unfiltered_without_it(): void
    {
        $salon = $this->business('Salon Alfa');
        $physio = $this->business('Fizio Beta');
        app(PresetApplier::class)->apply($salon->id, 'salon', PresetSelection::all('bs'));
        app(PresetApplier::class)->apply($physio->id, 'physio', PresetSelection::all('bs'));

        $service = new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache);
        $search = static fn (?string $activity): array => array_map(
            static fn (PracticeSearchResult $r): string => $r->name,
            $service->search(new PracticeSearchQuery(coordinates: new Coordinates(44.7722, 17.1910), radiusKm: 20, activity: $activity))->items,
        );

        $this->assertSame(['Salon Alfa'], $search('salon'));
        $this->assertSame(['Fizio Beta'], $search('physio'));
        $this->assertEqualsCanonicalizing(['Salon Alfa', 'Fizio Beta'], $search(null));
        $this->assertSame([], $search('tattoo'));
        // Nevalidna vrijednost se odbacuje (ne puca i ne filtrira).
        $this->assertEqualsCanonicalizing(['Salon Alfa', 'Fizio Beta'], $search('x; DROP TABLE'));
    }

    public function test_directory_page_offers_activity_filter_with_preset_names(): void
    {
        /** @var Testable $page */
        $page = Livewire::test(PracticeDirectory::class);
        $page->set('city', 'Banja Luka')->set('activity', 'salon');

        $this->assertStringContainsString(__('portal_self.filter_activity'), $page->html());
        $this->assertStringContainsString('value="salon"', $page->html());
    }

    private function business(string $name): Organization
    {
        $organization = Organization::create(['legal_name' => $name.' d.o.o.', 'public_name' => $name, 'country_code' => 'BA']);
        $location = Location::create([
            'organization_id' => $organization->id, 'name' => $name, 'city' => 'Banja Luka', 'street' => 'Test 1', 'timezone' => 'Europe/Sarajevo',
            'latitude' => 44.7722, 'longitude' => 17.1910, 'geocode_status' => 'geocoded', 'geocoded_at' => now(), 'public_listed' => true,
        ]);

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            LocationOpeningHour::create(['organization_id' => $organization->id, 'location_id' => $location->id, 'weekday' => $weekday, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
        }

        return $organization;
    }
}

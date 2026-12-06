<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Domain\Directory\LandingShowcase;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Pocetna stranica prikazuje STVARNE ordinacije iz imenika, pod istim uslovom vidljivosti kao
 * imenik (public_listed + radno vrijeme), i ne prikazuje sekciju kad ordinacija nema.
 */
final class LandingShowcaseTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(LandingShowcase::CACHE_KEY);
        // Izolacija od demo podataka u lokalnoj bazi: test broji samo ono sto sam napravi.
        DB::table('locations')->update(['public_listed' => false]);
    }

    public function test_only_listed_locations_with_opening_hours_are_shown(): void
    {
        $listed = $this->listedLocation('Vidljiva Ordinacija', 'Mostar', withHours: true);
        $this->listedLocation('Bez Radnog Vremena', 'Mostar', withHours: false);

        $data = app(LandingShowcase::class)->build();

        $this->assertSame(1, $data['practices']);
        $this->assertSame(1, $data['cities']);
        $this->assertSame(['Vidljiva Ordinacija'], array_column($data['featured'], 'name'));
        $this->assertSame((string) $listed->public_slug, $data['featured'][0]['slug']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Vidljiva Ordinacija')
            ->assertDontSee('Bez Radnog Vremena')
            ->assertSee('/ordinacije?city=Mostar', false);
    }

    public function test_landing_hides_practice_sections_when_directory_is_empty(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee(__('ui.landing_featured_title'))
            ->assertDontSee(__('ui.landing_stat_practices'));
    }

    public function test_landing_uses_canonical_open_now_resolver(): void
    {
        $this->listedLocation('Praznik Ordinacija', 'Tuzla', withHours: true);

        $this->app->instance(OpenNowResolver::class, new class implements OpenNowResolver
        {
            public function isOpenNow(Location $location, ?CarbonImmutable $atUtc = null): bool
            {
                return true;
            }
        });

        $data = app(LandingShowcase::class)->build();

        $this->assertTrue($data['featured'][0]['open_now'], 'Pocetna mora koristiti OpenNowResolver iz kontejnera (praznici, zatvaranja).');
    }

    private function listedLocation(string $name, string $city, bool $withHours): Location
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, [
            'name' => $name,
            'city' => $city,
            'public_listed' => true,
            'public_slug' => str($name)->slug()->toString().'-'.substr($organization->id, 0, 6),
        ]);

        if ($withHours) {
            $this->makeOpeningHours($location, 1, '08:00:00', '16:00:00');
        }

        return $location;
    }
}

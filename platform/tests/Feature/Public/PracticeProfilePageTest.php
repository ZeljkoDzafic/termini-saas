<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Location;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * HTML verzija javnog profila (routes/web.php "/ordinacije/{slug}",
 * App\Http\Controllers\Public\PracticeProfilePageController). Isti servis kao
 * Tests\Feature\Public\PracticeProfileEndpointTest (JSON), ovaj test dokazuje da HTML omotač ne
 * mijenja ponašanje (404 za neobjavljeno/nepostojeće, ne 500).
 */
final class PracticeProfilePageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_published_practice_profile_page_is_reachable_anonymously(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-'.Str::random(8);
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: $slug);

        $response = $this->get('/ordinacije/'.$slug);

        $response->assertOk();
        $response->assertSee($location->name);
    }

    public function test_unpublished_practice_returns_404_not_500(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-neobjavljena-'.Str::random(8);
        $this->makeLocation($organization, publicListed: false, publicSlug: $slug);

        $response = $this->get('/ordinacije/'.$slug);

        $response->assertNotFound();
    }

    public function test_nonexistent_slug_returns_404(): void
    {
        $response = $this->get('/ordinacije/ne-postoji-'.Str::random(8));

        $response->assertNotFound();
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija Profile Page '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Profile Page',
            'country_code' => 'BA',
        ]);
    }

    private function makeLocation(Organization $organization, bool $publicListed, ?string $publicSlug): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Profile Page',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => $publicListed,
            'public_slug' => $publicSlug,
        ]);
    }
}

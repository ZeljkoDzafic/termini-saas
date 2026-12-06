<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Location;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T805 (`contracts/openapi.yaml` "/public/practices/{slug}"). Ruta je registrovana centralno u
 * `routes/api.php` (`require __DIR__.'/public/practice-profile.php'`).
 */
final class PracticeProfileEndpointTest extends TestCase
{
    use DatabaseTransactions;

    public function test_published_and_verified_practice_is_reachable_anonymously(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-'.Str::random(8);
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: $slug);

        $response = $this->getJson('/public/practices/'.$slug);

        $response->assertOk();
        $response->assertJsonPath('location_id', $location->id);
        $response->assertJsonPath('public_slug', $slug);
        $response->assertJsonPath('name', $location->name);
        $response->assertJsonStructure([
            'location_id',
            'name',
            'public_slug',
            'city',
            'emergency_capable',
            'opening_hours',
            'languages',
            'accepting_new_patients',
            'services',
            'providers',
            'reviews',
            'sponsored',
        ]);
    }

    public function test_unpublished_practice_returns_404_not_500(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-neobjavljena-'.Str::random(8);
        $this->makeLocation($organization, publicListed: false, publicSlug: $slug);

        $response = $this->getJson('/public/practices/'.$slug);

        $response->assertNotFound();
        $response->assertJsonMissing(['location_id' => null]);
    }

    public function test_nonexistent_slug_returns_404(): void
    {
        $response = $this->getJson('/public/practices/ne-postoji-'.Str::random(8));

        $response->assertNotFound();
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija Public Endpoint '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Public Endpoint',
            'country_code' => 'BA',
        ]);
    }

    private function makeLocation(Organization $organization, bool $publicListed, ?string $publicSlug): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Public Endpoint',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => $publicListed,
            'public_slug' => $publicSlug,
        ]);
    }
}

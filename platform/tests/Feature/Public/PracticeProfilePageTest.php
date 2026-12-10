<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * HTML verzija javnog profila (routes/web.php "/biznisi/{slug}",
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

        $response = $this->get('/biznisi/'.$slug);

        $response->assertOk();
        $response->assertSee($location->name);
    }

    public function test_profile_carries_local_business_structured_data_without_private_fields(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-sd-'.Str::random(8);
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: $slug);
        $location->forceFill(['city' => 'Mostar', 'street' => 'Glavna 1', 'country_code' => 'BA'])->save();
        LocationOpeningHour::create(['organization_id' => $organization->id, 'location_id' => $location->id, 'weekday' => 1, 'opens_at' => '08:00:00', 'closes_at' => '16:00:00']);

        $html = $this->get('/biznisi/'.$slug)->assertOk()->getContent();
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));
        /** @var array<string, mixed> $data */
        $data = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('LocalBusiness', $data['@type']);
        $this->assertSame($location->name, $data['name']);
        $this->assertSame(url('/biznisi/'.$slug), $data['url']);
        $this->assertSame('Mostar', data_get($data, 'address.addressLocality'));
        $this->assertSame('Monday', data_get($data, 'openingHoursSpecification.0.dayOfWeek'));
        $this->assertSame('08:00', data_get($data, 'openingHoursSpecification.0.opens'));
        $this->assertArrayNotHasKey('aggregateRating', $data, 'Bez objavljenih recenzija nema ocjene.');
        $this->assertArrayNotHasKey('review', $data, 'Komentari recenzija ne idu u structured data.');
    }

    public function test_sitemap_lists_public_profiles_and_robots_points_to_it(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-sm-'.Str::random(8);
        $this->makeLocation($organization, publicListed: true, publicSlug: $slug);
        $hidden = 'ordinacija-skrivena-'.Str::random(8);
        $this->makeLocation($organization, publicListed: false, publicSlug: $hidden);

        $xml = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString(url('/biznisi/'.$slug), $xml);
        $this->assertStringNotContainsString($hidden, $xml);
        $this->assertStringContainsString('Sitemap: ', (string) file_get_contents(public_path('robots.txt')));
    }

    public function test_unpublished_practice_returns_404_not_500(): void
    {
        $organization = $this->makeOrganization();
        $slug = 'ordinacija-neobjavljena-'.Str::random(8);
        $this->makeLocation($organization, publicListed: false, publicSlug: $slug);

        $response = $this->get('/biznisi/'.$slug);

        $response->assertNotFound();
    }

    public function test_nonexistent_slug_returns_404(): void
    {
        $response = $this->get('/biznisi/ne-postoji-'.Str::random(8));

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

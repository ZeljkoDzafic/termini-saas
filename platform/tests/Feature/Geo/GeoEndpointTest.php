<?php

namespace Tests\Feature\Geo;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GeoFixture;
use Tests\TestCase;

class GeoEndpointTest extends TestCase
{
    use DatabaseTransactions;
    use GeoFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['geo.kosovo_mode' => 'serbia']);
        $this->seedGeoFixture();
    }

    #[Test]
    public function cities_endpoint_is_public_and_returns_json(): void
    {
        $response = $this->getJson('/geo/cities?q=cacak&country=RS');

        $response->assertOk()->assertJsonPath('data.0.name_latin', 'Čačak')->assertJsonPath('data.0.country', 'RS')->assertJsonPath('data.0.area', 'centralna');
        $this->assertStringContainsString('max-age=', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function cities_endpoint_shows_bosnian_entity_and_region_label(): void
    {
        $this->getJson('/geo/cities?q=banja')->assertOk()->assertJsonPath('data.0.area', 'srp')->assertJsonPath('data.0.name', 'Banja Luka');
    }

    #[Test]
    public function cyrillic_locale_returns_cyrillic_names(): void
    {
        app()->setLocale('sr-Cyrl');
        $this->getJson('/geo/cities?q=cacak')->assertOk()->assertJsonPath('data.0.name', 'Чачак')->assertJsonPath('data.0.name_latin', 'Čačak');
    }

    #[Test]
    public function input_is_validated(): void
    {
        $this->getJson('/geo/cities?country=SRB')->assertStatus(422);
        $this->getJson('/geo/cities?q='.str_repeat('a', 61))->assertStatus(422);
        $this->getJson('/geo/cities?limit=500')->assertStatus(422);
    }

    #[Test]
    public function endpoint_is_rate_limited(): void
    {
        config(['geo.route.rate_limit_per_minute' => 3]);
        $limit = 3;
        for ($i = 0; $i < $limit; $i++) {
            $this->getJson('/geo/cities?q=sar')->assertOk();
        }
        $this->getJson('/geo/cities?q=sar')->assertStatus(429);
    }

    #[Test]
    public function countries_endpoint_hides_kosovo_in_serbia_mode(): void
    {
        $codes = array_column($this->getJson('/geo/countries')->assertOk()->json('data'), 'code');
        $this->assertNotContains('XK', $codes);
        $this->assertContains('RS', $codes);
    }
}

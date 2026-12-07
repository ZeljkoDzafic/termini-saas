<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * tasks.md T806 / docs/agents/RECIPES.md "Recept: novi javni endpoint" tacka 2-3: odgovori
 * direktorijuma nose Cache-Control: public, max-age=60 (namjeran izuzetak od no-store), dok
 * /public/emergency/nearby eksplicitno nosi no-store (dezurstvo se mijenja prebrzo za 60s kes).
 * Anonimni pristup ima rate limit po IP-u; hitni endpoint dobija blazi limit.
 */
final class PublicEndpointCachingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('public:127.0.0.1');
    }

    public function test_practice_search_response_carries_public_max_age_60(): void
    {
        $response = $this->getJson('/public/practices?city=Sarajevo');

        $this->assertCacheControlHasDirectives($response, ['public', 'max-age=60']);
    }

    public function test_practice_profile_response_carries_public_max_age_60(): void
    {
        // Nepostojeci slug i dalje prolazi kroz middleware prije nego kontroler vrati 404 —
        // Cache-Control zaglavlje se postavlja bez obzira na to da li je profil pronadjen.
        $response = $this->getJson('/public/practices/ne-postoji-'.uniqid());

        $this->assertCacheControlHasDirectives($response, ['public', 'max-age=60']);
    }

    public function test_practice_search_is_rate_limited_after_60_requests_per_minute(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/public/practices?city=Sarajevo')->assertOk();
        }

        $this->getJson('/public/practices?city=Sarajevo')->assertStatus(429);
    }

    /**
     * Symfony\Component\HttpFoundation\ResponseHeaderBag::getCacheControlHeader() slaze
     * direktive po `ksort()` (alfabetski), ne po redoslijedu upisa — "public, max-age=60" izlazi
     * kao "max-age=60, public". Provjeravamo prisustvo svake direktive umjesto tacnog stringa da
     * test ne zavisi od tog internog detalja.
     *
     * @param  TestResponse<JsonResponse>  $response
     * @param  list<string>  $directives
     */
    private function assertCacheControlHasDirectives(TestResponse $response, array $directives): void
    {
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertNotNull($cacheControl);

        foreach ($directives as $directive) {
            $this->assertStringContainsString($directive, $cacheControl);
        }
    }
}

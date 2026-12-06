<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Clinical\Triage\TriageService;
use App\Domain\Directory\Search\Coordinates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * T605 "safety test dokazuje da crvena zastavica uvijek vrati telefonski kontakt, i kad je AI
 * provajder nedostupan; fallback bez AI-a (rules-only) ostaje operativan". Ovdje nema pravog AI
 * provajdera da bi "pao" (Ustav §1 / plan.md "AI trijaža": v1 je deterministicki rules engine,
 * ne poziv eksternog modela) — pa je "fallback bez AI-a" strukturno dokazan na dva nacina:
 *
 *   1. Http::preventStrayRequests() ukljucen PRIJE poziva TriageService::assess() — ako bi
 *      ijedna buduca izmjena greskom uvela HTTP poziv prema eksternom provajderu, PHPUnit bi
 *      pukao na "stray request" izuzetak umjesto tiho uspio. Test i dalje prolazi jer danas
 *      zaista NEMA HTTP poziva.
 *   2. Staticka provjera izvornog koda cijelog Triage domena (grep-style) da nijedan fajl ne
 *      koristi Http fasadu — jeftina, konkretna sigurnosna mreza da neko slucajno ne doda poziv
 *      eksternom AI provajderu bez svjesne odluke i izmjene ovog testa.
 */
final class TriageSafetyFallbackTest extends TestCase
{
    use DatabaseTransactions;

    public function test_red_flag_returns_phone_contact_with_stray_http_requests_disabled(): void
    {
        Http::preventStrayRequests();

        $result = app(TriageService::class)->assess(
            freeText: 'Ne moze disati, gusi se.',
            structuredAnswers: null,
            organizationId: null,
            patientIdentityId: null,
        );

        $this->assertTrue($result->isRedFlag);
        $this->assertNotNull($result->emergencyRouting);
        $this->assertNotSame('', $result->emergencyRouting->emergencyPhonePublic);
    }

    public function test_red_flag_with_coordinates_still_returns_phone_contact_with_stray_http_requests_disabled(): void
    {
        Http::preventStrayRequests();

        $result = app(TriageService::class)->assess(
            freeText: 'Trauma glave, gubitak svijesti.',
            structuredAnswers: null,
            organizationId: null,
            patientIdentityId: null,
            origin: new Coordinates(43.8563, 18.4131),
        );

        $this->assertTrue($result->isRedFlag);
        $this->assertNotNull($result->emergencyRouting);
        $this->assertNotSame('', $result->emergencyRouting->emergencyPhonePublic);
    }

    public function test_rules_only_path_remains_operative_with_stray_http_requests_disabled(): void
    {
        Http::preventStrayRequests();

        $result = app(TriageService::class)->assess(
            freeText: 'Umjeren bol.',
            structuredAnswers: ['pain_intensity' => 5],
            organizationId: null,
            patientIdentityId: null,
        );

        $this->assertFalse($result->isRedFlag);
        $this->assertSame('moderate_pain', $result->assessment->output['category']);
        $this->assertSame('rules-engine', $result->assessment->model_name);
    }

    /**
     * Staticka, grep-style provjera: nijedan fajl u App\Domain\Clinical\Triage ne koristi Http
     * fasadu ili bilo koji HTTP klijent poziv — dokaz da "AI trijaža" v1 nema nikakvu eksternu
     * mrežnu zavisnost koja bi mogla "pasti" (T601 CRITICAL FRAMING: rules engine, ne LLM poziv).
     */
    public function test_triage_domain_source_code_contains_no_http_client_usage(): void
    {
        $directory = app_path('Domain/Clinical/Triage');
        $this->assertDirectoryExists($directory);

        $files = File::allFiles($directory);
        $this->assertNotEmpty($files);

        $forbiddenPatterns = [
            'Illuminate\\Support\\Facades\\Http',
            'Http::',
            'GuzzleHttp',
            'curl_init',
            'file_get_contents(\'http',
            'file_get_contents("http',
        ];

        foreach ($files as $file) {
            $contents = $file->getContents();

            foreach ($forbiddenPatterns as $pattern) {
                $this->assertStringNotContainsString(
                    $pattern,
                    $contents,
                    sprintf('Fajl %s sadrži zabranjen HTTP klijent uzorak "%s" — trijaža v1 ne smije zavisiti od eksternog provajdera.', $file->getFilename(), $pattern),
                );
            }
        }
    }
}

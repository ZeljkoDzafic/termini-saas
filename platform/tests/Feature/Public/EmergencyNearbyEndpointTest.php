<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Emergency\DutyShiftService;
use App\Models\EmergencyRoutingLog;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T902/T903 (`contracts/openapi.yaml` "/public/emergency/nearby", EMERGENCY-CARE.md
 * "Redoslijed prikaza"). Ruta je registrovana centralno u `routes/api.php`
 * (`require __DIR__.'/public/emergency.php'`).
 *
 * Ustav §1/§8: ova grupa testova dokazuje da HTTP sloj ne narušava garancije već dokazane u
 * EmergencyRouterTest (telefon uvijek prisutan, odgovor nikad prazan, nepublikovana smjena
 * nikad vidljiva) i da kontroler ne dodaje nikakvo dodatno logovanje sirovih koordinata/zahtjeva.
 */
final class EmergencyNearbyEndpointTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * Banja Luka koordinate — isto porijeklo kao EmergencyRouterTest; nijedna dežurna
     * ordinacija ne postoji u ovoj transakciji, pa mora doći do najšireg radijusa bez rezultata.
     */
    private function banjaLukaQuery(): string
    {
        return http_build_query(['lat' => 44.7722, 'lng' => 17.1910]);
    }

    public function test_works_fully_anonymously_with_coordinates(): void
    {
        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery());

        $response->assertOk();
        $response->assertJsonStructure([
            'emergency_notice',
            'emergency_phone_public',
            'results',
            'radius_expanded_to_km',
        ]);
    }

    public function test_response_always_contains_phone_even_with_no_duty_location_in_any_radius(): void
    {
        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery());

        $response->assertOk();
        $response->assertJsonPath('results', []);
        $this->assertEquals(100.0, $response->json('radius_expanded_to_km'));
        $this->assertNotEmpty($response->json('emergency_phone_public'));
        $this->assertNotEmpty($response->json('emergency_notice'));
    }

    public function test_response_always_contains_phone_when_neither_coordinates_nor_city_are_given(): void
    {
        // Ustav §8: korisnik koji tek otvori hitnu stranicu (bez GPS dozvole, bez unesenog
        // grada) MORA odmah vidjeti telefon — ne tek nakon sto unese lokaciju.
        $response = $this->getJson('/public/emergency/nearby');

        $response->assertOk();
        $this->assertNotEmpty($response->json('emergency_phone_public'));
        $this->assertNotEmpty($response->json('emergency_notice'));
        $response->assertJsonPath('results', []);
        $response->assertJsonPath('radius_expanded_to_km', null);
    }

    public function test_response_always_contains_phone_when_city_does_not_match_any_location(): void
    {
        // GPS ne smije biti jedini ulaz — ručni unos grada je obavezna alternativa (isti princip
        // kao T803), ali čak i kad uneseni grad ne postoji u bazi telefon i dalje mora biti tu.
        $response = $this->getJson('/public/emergency/nearby?city='.urlencode('Grad-koji-ne-postoji-'.uniqid()));

        $response->assertOk();
        $this->assertNotEmpty($response->json('emergency_phone_public'));
        $response->assertJsonPath('results', []);
    }

    public function test_phone_and_notice_are_present_and_precede_results_in_json_structure(): void
    {
        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery());

        $response->assertOk();

        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        // (d) Eksplicitna provjera prisustva telefona, ne samo opšte strukture — Ustav §8:
        // "telefon prije bilo kakvog booking koraka" se ovdje kodira kao strukturna garancija:
        // i notice i telefon MORAJU postojati i MORAJU prethoditi listi dežurnih ordinacija.
        $this->assertArrayHasKey('emergency_phone_public', $payload);
        $this->assertIsString($payload['emergency_phone_public']);
        $this->assertNotEmpty($payload['emergency_phone_public']);

        $keys = array_keys($payload);
        $phoneIndex = array_search('emergency_phone_public', $keys, true);
        $noticeIndex = array_search('emergency_notice', $keys, true);
        $resultsIndex = array_search('results', $keys, true);

        $this->assertNotFalse($phoneIndex);
        $this->assertNotFalse($noticeIndex);
        $this->assertNotFalse($resultsIndex);
        $this->assertLessThan($resultsIndex, $phoneIndex, 'Telefon mora biti strukturno prije liste dežurnih ordinacija (Ustav §8).');
        $this->assertLessThan($resultsIndex, $noticeIndex, 'Upozorenje mora biti strukturno prije liste dežurnih ordinacija.');
    }

    public function test_finds_duty_location_via_http_and_maps_expected_fields(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, [
            'emergency_capable' => true,
            'public_listed' => true,
            'geocode_status' => 'geocoded',
            // ~40 km od Banja Luke (van prvog koraka od 10 km, unutar 50 km koraka) — isto
            // porijeklo kao EmergencyRouterTest.
            'latitude' => 45.0500,
            'longitude' => 17.4000,
        ]);
        app(TenantContext::class)->set($organization->id);

        $dutyService = new DutyShiftService;
        $shift = $dutyService->create(
            $location,
            new TimeRange(CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHours(6)),
            walkInOnly: false,
            contactPhone: '+387051112233',
        );
        $dutyService->publish($shift);

        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery());

        $response->assertOk();
        $response->assertJsonCount(1, 'results');
        $response->assertJsonPath('results.0.location_id', $location->id);
        $response->assertJsonPath('results.0.phone', '+387051112233');
        $response->assertJsonPath('results.0.walk_in_only', false);
        $response->assertJsonPath('results.0.booking_available', true);
        $this->assertNotNull($response->json('radius_expanded_to_km'));
    }

    public function test_unpublished_duty_shift_is_never_visible_over_http(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, [
            'emergency_capable' => true,
            'public_listed' => true,
            'geocode_status' => 'geocoded',
            'latitude' => 44.7800,
            'longitude' => 17.2000,
        ]);
        app(TenantContext::class)->set($organization->id);

        $dutyService = new DutyShiftService;
        $dutyService->create($location, new TimeRange(CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHours(6)));
        // Namjerno BEZ publish() — draft smjena se nikad ne prikazuje javno.

        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery());

        $response->assertOk();
        $response->assertJsonPath('results', []);
    }

    public function test_invalid_coordinates_return_bad_request_not_server_error(): void
    {
        $response = $this->getJson('/public/emergency/nearby?lat=999&lng=17.19');

        $response->assertStatus(400);
    }

    /**
     * NEGATIVNI test (ADR-0009 / docs/TESTING.md "Privatnost"): kontroler ne smije dodati
     * nikakvo dodatno logovanje sirovog zahtjeva/koordinata pored onoga što EmergencyRouter već
     * radi (bez PII, bez koordinata) — provjeravamo i aplikacioni log (spy) i sam upisani red.
     */
    public function test_routing_log_never_contains_patient_identity_or_coordinates_over_http(): void
    {
        Log::spy();

        $response = $this->getJson('/public/emergency/nearby?'.$this->banjaLukaQuery().'&lang=bs');

        $response->assertOk();

        // @phpstan-ignore staticMethod.notFound (Log::spy() vraca Mockery spy; shouldNotHaveReceived postoji u runtime-u, facade stub ga ne zna)
        Log::shouldNotHaveReceived('info');
        // @phpstan-ignore staticMethod.notFound (Log::spy() vraca Mockery spy; shouldNotHaveReceived postoji u runtime-u, facade stub ga ne zna)
        Log::shouldNotHaveReceived('debug');
        // @phpstan-ignore staticMethod.notFound (Log::spy() vraca Mockery spy; shouldNotHaveReceived postoji u runtime-u, facade stub ga ne zna)
        Log::shouldNotHaveReceived('warning');
        // @phpstan-ignore staticMethod.notFound (Log::spy() vraca Mockery spy; shouldNotHaveReceived postoji u runtime-u, facade stub ga ne zna)
        Log::shouldNotHaveReceived('error');

        $log = EmergencyRoutingLog::query()->latest('occurred_at')->firstOrFail();

        $this->assertArrayNotHasKey('patient_identity_id', $log->getAttributes());
        $this->assertArrayNotHasKey('latitude', $log->getAttributes());
        $this->assertArrayNotHasKey('longitude', $log->getAttributes());
        $this->assertSame(
            ['occurred_at', 'requested_language', 'radius_km', 'results_count', 'served_location_id', 'red_flag', 'outcome', 'context'],
            $log->getFillable(),
        );
        $this->assertSame('bs', $log->requested_language);
    }
}

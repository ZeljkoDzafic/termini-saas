<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\Service;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T503 (tasks.md, spec.md US-09, docs/agents/RECIPES.md "Recept: novi javni endpoint"): javni
 * slot discovery endpoint radi potpuno anonimno i vraca ISKLJUCIVO agregiranu slobodu (start/end
 * slobodnog slota, provider/location/service ID) — nikad broj termina po pacijentu, identitet
 * drugih pacijenata, appointment_id postojecih rezervacija, niti bilo sta iz
 * organization_patient_records. Zauzeti intervali uticu na odgovor samo tako sto se NE pojave.
 *
 * Ruta se registruje centralno u routes/api.php (`require __DIR__.'/public/slots.php';`).
 *
 * Fiksni datum 2027-01-04 (ponedjeljak po Evropi/Sarajevu, januar — CET bez DST dvosmislenosti,
 * isti obrazac kao tests/Feature/Availability/TimezoneTest) umjesto relativnog "now" — test ne
 * smije mijenjati ponasanje zavisno od dana u sedmici u kojem se pokrece.
 */
final class PublicSlotDiscoveryTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private const MONDAY_UTC = '2027-01-04T00:00:00Z';

    private const TIMEZONE = 'Europe/Sarajevo';

    protected function setUp(): void
    {
        parent::setUp();

        // Dijeli "throttle:public" kantu sa /public/practices — ciscenje sprjecava da redoslijed
        // testova u punom suite-u (npr. poslije PublicEndpointCachingTest koji namjerno potrosi
        // limit) pretvori legitiman zahtjev u 429.
        RateLimiter::clear('public:127.0.0.1');
    }

    public function test_endpoint_works_fully_anonymously_without_any_auth_headers(): void
    {
        [, $location, , $service] = $this->makeBookableFixture();

        // Namjerno NIKAKAV header (ni Authorization, ni X-Organization-Id) — javno otkrivanje
        // slotova mora raditi potpuno anonimno (spec.md US-09/US-10).
        $response = $this->getJson($this->url($location, $service));

        $response->assertOk();
        $response->assertJsonStructure(['from', 'to', 'items']);
    }

    public function test_returns_free_slots_derived_from_location_opening_hours(): void
    {
        [, $location, $provider, $service] = $this->makeBookableFixture();

        $response = $this->getJson($this->url($location, $service));

        $response->assertOk();
        $items = $this->items($response);

        // Radno vrijeme 08-16 po Sarajevu, usluga 60 min, bez buffera => tacno 8 slobodnih slotova.
        $this->assertCount(8, $items);

        $expectedFirstStart = CarbonImmutable::parse('2027-01-04T08:00:00', self::TIMEZONE);
        $this->assertTrue(
            CarbonImmutable::parse((string) $items[0]['starts_at'])->equalTo($expectedFirstStart),
            sprintf(
                'Prvi slobodan slot mora poceti u 08:00 po lokacijskom vremenu (07:00 UTC). Dobijeno: %s',
                (string) $items[0]['starts_at'],
            ),
        );

        foreach ($items as $item) {
            $this->assertSame($location->id, $item['location_id']);
            $this->assertSame($service->id, $item['service_id']);
            $this->assertSame($provider->id, $item['provider_id']);
        }
    }

    public function test_location_without_opening_hours_is_publicly_invisible_by_design(): void
    {
        // AVAILABILITY-CLOSURES.md "Edge case-ovi" / OpeningHoursResolver: lokacija bez ijednog
        // location_opening_hours reda nema osnovu za presjek dostupnosti — javno je nevidljiva
        // (prazna lista, ne greska i ne "cijeli dan slobodan").
        [, $location, , $service] = $this->makeBookableFixture(withOpeningHours: false);

        $response = $this->getJson($this->url($location, $service));

        $response->assertOk();
        $this->assertSame([], $this->items($response));
    }

    public function test_busy_interval_is_never_returned_as_free(): void
    {
        [, $location, $provider, $service] = $this->makeBookableFixture();

        // Zauzece 10:00-11:00 po lokacijskom vremenu (postojeci termin drugog pacijenta).
        $busyStart = CarbonImmutable::parse('2027-01-04T10:00:00', self::TIMEZONE)->setTimezone('UTC');
        $busyEnd = CarbonImmutable::parse('2027-01-04T11:00:00', self::TIMEZONE)->setTimezone('UTC');

        ProviderBusyInterval::create([
            'provider_id' => $provider->id,
            'slot' => new TimeRange($busyStart, $busyEnd),
            'active' => true,
        ]);

        $response = $this->getJson($this->url($location, $service));

        $response->assertOk();
        $items = $this->items($response);

        // 08-10 (2 slota) + 11-16 (5 slotova) = 7; sat 10-11 je nestao iz slobode.
        $this->assertCount(7, $items);

        foreach ($items as $item) {
            $slotStart = CarbonImmutable::parse((string) $item['starts_at']);
            $slotEnd = CarbonImmutable::parse((string) $item['ends_at']);

            $this->assertTrue(
                $slotEnd->lessThanOrEqualTo($busyStart) || $slotStart->greaterThanOrEqualTo($busyEnd),
                sprintf(
                    'Slot %s - %s se preklapa sa zauzetim intervalom %s - %s: zauzet interval se NIKAD ne smije vratiti kao slobodan.',
                    $slotStart->toIso8601String(),
                    $slotEnd->toIso8601String(),
                    $busyStart->toIso8601String(),
                    $busyEnd->toIso8601String(),
                ),
            );
        }
    }

    public function test_response_never_leaks_patient_or_appointment_details(): void
    {
        [$organization, $location, $provider, $service] = $this->makeBookableFixture();

        // Stvaran postojeci termin sa pacijentom prepoznatljivog (sintetickog) imena — nista od
        // ovoga ne smije procuriti u javni odgovor, ni kao kljuc ni kao vrijednost.
        $secretName = 'TAJNA-PACIJENTICA-A83Z';
        $patient = PatientIdentity::create(['legal_name_enc' => $secretName]);

        $appointmentStart = CarbonImmutable::parse('2027-01-04T10:00:00', self::TIMEZONE)->setTimezone('UTC');
        $appointmentEnd = CarbonImmutable::parse('2027-01-04T11:00:00', self::TIMEZONE)->setTimezone('UTC');

        $appointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $patient->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'slot' => new TimeRange($appointmentStart, $appointmentEnd),
            'status' => 'confirmed',
        ]);

        ProviderBusyInterval::create([
            'provider_id' => $provider->id,
            'appointment_id' => $appointment->id,
            'slot' => new TimeRange($appointmentStart, $appointmentEnd),
            'active' => true,
        ]);

        $response = $this->getJson($this->url($location, $service));

        $response->assertOk();

        // Strukturna provjera: cijeli sirovi JSON (kljucevi I vrijednosti) ne sadrzi nijedno
        // pacijentsko/rezervacijsko polje (acceptance T503).
        $raw = (string) $response->getContent();
        foreach ([
            'patient_identity_id',
            'organization_patient_record',
            'appointment_id',
            'triage_summary',
            $patient->id,
            $appointment->id,
            $secretName,
        ] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $raw,
                sprintf('Javni slot discovery odgovor ne smije sadrzavati "%s".', $forbidden),
            );
        }

        // Svaka stavka smije imati TACNO javna polja agregirane slobode — nista vise.
        $items = $this->items($response);
        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertEqualsCanonicalizing(
                ['starts_at', 'ends_at', 'provider_id', 'location_id', 'service_id'],
                array_keys($item),
            );
        }
    }

    public function test_hidden_location_and_non_public_service_are_a_uniform_404(): void
    {
        [$organization, $location, , $service] = $this->makeBookableFixture();

        $hiddenLocation = $this->makeLocation($organization, ['public_listed' => false]);
        $privateService = $this->makeService($organization, ['public' => false]);
        $staffOnlyService = $this->makeService($organization, ['public' => true, 'booking_mode' => 'staff_only']);

        // public_listed=false lokacija, nejavna usluga i staff_only usluga su za javni kanal
        // NEPOSTOJECE — sve tri vracaju istu 404, bez otkrivanja da resurs postoji.
        $this->getJson($this->url($hiddenLocation, $service))->assertNotFound();
        $this->getJson($this->url($location, $privateService))->assertNotFound();
        $this->getJson($this->url($location, $staffOnlyService))->assertNotFound();
    }

    public function test_missing_required_parameters_return_422_not_500(): void
    {
        $this->getJson('/public/slots')->assertStatus(422);
        $this->getJson('/public/slots?location_id=not-a-uuid&service_id=also-not')->assertStatus(422);
    }

    public function test_route_carries_public_throttle_and_cache_control_middleware(): void
    {
        // Puni 429 scenario za "throttle:public" grupu vec dokazuje
        // PublicEndpointCachingTest::test_practice_search_is_rate_limited_after_60_requests_per_minute
        // — ovdje se (namjerno jeftino) assertuje samo da OVA ruta nosi iste middleware-e.
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(static fn (RegisteredRoute $route): bool => $route->uri() === 'public/slots');

        $this->assertNotNull($route, 'Ruta public/slots mora biti registrovana (require routes/public/slots.php u routes/api.php).');

        $middleware = $route->gatherMiddleware();
        $this->assertContains('throttle:public', $middleware);
        $this->assertContains('cache.control:public, max-age=60', $middleware);
    }

    /**
     * Minimalan javno bukabilan scenario: javno izlistana lokacija (Evropa/Sarajevo) sa radnim
     * vremenom ponedjeljkom 08-16, angazovan stomatolog sa istim rasporedom, stolica i JAVNA
     * usluga od 60 minuta. Radno vrijeme (location_opening_hours) je obavezan dio fixture-a —
     * bez njega je lokacija javno nevidljiva po dizajnu (vidi poseban test).
     *
     * @return array{0: Organization, 1: Location, 2: Provider, 3: Service}
     */
    private function makeBookableFixture(bool $withOpeningHours = true): array
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, ['public_listed' => true]);

        $monday = CarbonImmutable::parse(self::MONDAY_UTC)->setTimezone(self::TIMEZONE);
        $this->assertSame(1, $monday->dayOfWeek, 'Test pretpostavka: 2027-01-04 mora biti ponedjeljak po Sarajevu.');

        if ($withOpeningHours) {
            $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '16:00:00');
        }

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '16:00:00');
        $this->makeChair($organization, $location);

        $service = $this->makeService($organization, ['public' => true, 'duration_min' => 60]);

        return [$organization, $location, $provider, $service];
    }

    private function url(Location $location, Service $service): string
    {
        return '/public/slots?'.http_build_query([
            'location_id' => $location->id,
            'service_id' => $service->id,
            'from' => self::MONDAY_UTC,
            'to' => '2027-01-05T00:00:00Z',
        ]);
    }

    /**
     * Stavke odgovora, tipizirane na TACNO javni oblik iz SlotDiscoveryService::publicFreeSlots()
     * — test koji bi dobio nesto sire od ovog oblika pada na assertEqualsCanonicalizing provjeri
     * kljuceva u test_response_never_leaks_patient_or_appointment_details().
     *
     * @param  TestResponse<JsonResponse>  $response
     * @return list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string}>
     */
    private function items(TestResponse $response): array
    {
        /** @var list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string}> $items */
        $items = $response->json('items');

        return $items;
    }
}

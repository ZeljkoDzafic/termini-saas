<?php

declare(strict_types=1);

namespace Tests\Feature\Emergency;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\DutyShiftService;
use App\Domain\Emergency\EmergencyReserveService;
use App\Domain\Emergency\EmergencyRouter;
use App\Domain\Scheduling\SlotFinder;
use App\Models\EmergencyRoutingLog;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * SIGURNOSNI TEST — Ustav §1 / docs/TESTING.md "Sigurnosni testovi hitnog toka". Ova kategorija
 * testova se ne smije preskociti ni odgoditi:
 *
 *   - crvena zastavica UVIJEK vraca telefon;
 *   - odgovor NIKAD nije prazan — radijus se siri, vraca se javni broj;
 *   - `emergency_routing_logs` red NE SADRZI patient_identity_id ni koordinate (negativni test);
 *   - rezervisani hitni slot nije vidljiv normalnom SlotFinder-u ali JESTE hitnom kanalu.
 */
final class EmergencyRouterTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * Banja Luka koordinate — koristimo ih kao "porijeklo" upita; nijedna dezurna ordinacija ne
     * postoji u bazi u ovom testu, pa MORA doci do najsireg radijusa bez rezultata.
     */
    private function banjaLukaOrigin(): Coordinates
    {
        return new Coordinates(44.7722, 17.1910);
    }

    public function test_red_flag_response_always_includes_phone_and_notice_even_with_no_duty_locations(): void
    {
        $router = new EmergencyRouter;

        $response = $router->route($this->banjaLukaOrigin(), redFlag: true);

        $this->assertNotEmpty($response->emergencyPhonePublic);
        $this->assertNotEmpty($response->emergencyNotice);
        $this->assertStringContainsString('hitn', mb_strtolower($response->emergencyNotice));
    }

    public function test_response_is_never_empty_and_radius_expands_to_maximum_when_nothing_found(): void
    {
        $router = new EmergencyRouter;

        $response = $router->route($this->banjaLukaOrigin(), redFlag: false);

        // Ustav §1 / EMERGENCY-CARE.md "Kad nema dezurne ordinacije": NIKAD prazan ekran —
        // locations moze biti prazna lista, ali notice+telefon MORAJU postojati, i radijus mora
        // biti prosiren do maksimuma (100 km) kad nema nikoga.
        $this->assertSame([], $response->locations);
        $this->assertNotEmpty($response->emergencyPhonePublic);
        $this->assertNotEmpty($response->emergencyNotice);
        $this->assertSame(100.0, $response->radiusExpandedToKm);
    }

    public function test_finds_duty_location_and_reports_expanded_radius_when_only_found_on_wider_radius(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, [
            'emergency_capable' => true,
            'public_listed' => true,
            'geocode_status' => 'geocoded',
            // ~40 km od Banja Luke (van prvog koraka od 10 km, unutar 50 km koraka).
            'latitude' => 45.0500,
            'longitude' => 17.4000,
        ]);
        app(TenantContext::class)->set($organization->id);

        $shiftStart = CarbonImmutable::now()->subHour();
        $shiftEnd = CarbonImmutable::now()->addHours(6);

        $dutyService = new DutyShiftService;
        $shift = $dutyService->create($location, new TimeRange($shiftStart, $shiftEnd), walkInOnly: false, contactPhone: '+387051234567');
        $dutyService->publish($shift);

        $router = new EmergencyRouter;
        $response = $router->route($this->banjaLukaOrigin(), redFlag: false);

        $this->assertNotEmpty($response->locations, 'Dezurna lokacija u sirem radijusu mora biti pronadjena.');
        $this->assertNotEmpty($response->emergencyPhonePublic);
        $this->assertNotEmpty($response->emergencyNotice);
        $this->assertNotNull($response->radiusExpandedToKm, 'Radijus je morao biti prosiren jer lokacija nije u prvom (10km) koraku.');
        $this->assertSame($location->id, $response->locations[0]->locationId);
        $this->assertSame('+387051234567', $response->locations[0]->phone);
    }

    public function test_unpublished_duty_shift_is_never_visible_to_router(): void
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
        // Namjerno NE publish() — draft smjena se nikad ne prikazuje javno (EMERGENCY-CARE.md).

        $router = new EmergencyRouter;
        $response = $router->route($this->banjaLukaOrigin(), redFlag: false);

        $this->assertSame([], $response->locations, 'Nepublikovana smjena ne smije biti vidljiva EmergencyRouter-u.');
    }

    /**
     * NEGATIVNI test (ADR-0009 / docs/TESTING.md "Privatnost"): emergency_routing_logs red NE
     * SADRZI patient_identity_id ni koordinate — provjeravamo i na nivou modela (nema takvih
     * fillable/cast polja) i na nivou stvarno upisanog reda u bazi.
     */
    public function test_routing_log_never_contains_patient_identity_or_coordinates(): void
    {
        $router = new EmergencyRouter;
        $router->route($this->banjaLukaOrigin(), redFlag: true, language: 'bs');

        $log = EmergencyRoutingLog::query()->latest('occurred_at')->firstOrFail();

        $this->assertArrayNotHasKey('patient_identity_id', $log->getAttributes());
        $this->assertArrayNotHasKey('latitude', $log->getAttributes());
        $this->assertArrayNotHasKey('longitude', $log->getAttributes());
        $this->assertNotContains('patient_identity_id', $log->getFillable());

        // Strukturna garancija, ne samo disciplinska: model FIZICKI nema ta polja u $fillable,
        // pa se ne mogu ni slucajno upisati kroz ovaj model.
        $this->assertSame(
            ['occurred_at', 'requested_language', 'radius_km', 'results_count', 'served_location_id', 'red_flag', 'outcome', 'context'],
            $log->getFillable(),
        );
        $this->assertTrue($log->red_flag);
    }

    /**
     * T904 / Ustav §1: rezervisani hitni slot (services.emergency_reserve_slots_per_day) NIJE
     * vidljiv normalnom SlotFinder-u, ali JESTE vidljiv hitnom kanalu
     * (EmergencyReserveService) — ista podatkovna osnova, razlicit "kanal" gledanja.
     */
    public function test_emergency_reserved_slot_is_hidden_from_normal_slot_finder_but_visible_to_emergency_channel(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(1, $monday->dayOfWeek);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '09:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '09:00:00');
        $this->makeChair($organization, $location);

        // Radno vrijeme daje TACNO dva slota od 30 min (08:00-08:30, 08:30-09:00); rezervisemo
        // 1 po danu za hitni kanal — hronoloski ZADNJI slot (08:30-09:00) postaje rezervisan.
        $service = $this->makeService($organization, [
            'duration_min' => 30,
            'emergency_reserve_slots_per_day' => 1,
        ]);

        $slotFinder = app(SlotFinder::class);
        $normalSlots = $slotFinder->find($service, $location, $monday, $monday->addDay());

        $emergencyService = app(EmergencyReserveService::class);
        $emergencySlots = $emergencyService->findEmergencySlots($service, $location, $monday, $monday->addDay());
        $reservedOnly = $emergencyService->reservedOnly($service, $location, $monday, $monday->addDay());

        $this->assertCount(1, $normalSlots, 'Normalan SlotFinder vidi SAMO nerezervisani slot.');
        $this->assertFalse($normalSlots[0]->emergencyReserved);

        $this->assertCount(2, $emergencySlots, 'Hitni kanal vidi OBA slota, ukljucujuci rezervisanu kvotu.');
        $this->assertCount(1, $reservedOnly);
        $this->assertTrue($reservedOnly[0]->emergencyReserved);

        // Normalan kanal nikad ne smije vidjeti bas TAJ rezervisani slot pod bilo kojim imenom.
        foreach ($normalSlots as $slot) {
            $this->assertNotSame($reservedOnly[0]->start->toIso8601String(), $slot->start->toIso8601String());
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\AbsenceService;
use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\ClosureImpactAnalyzer;
use App\Domain\Availability\ClosureService;
use App\Domain\Availability\IntervalSet;
use App\Domain\Availability\OpeningHoursResolver;
use App\Domain\Availability\UnresolvedAppointmentImpactException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\EmergencyDutyShift;
use App\Models\LocationClosure;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * docs/TESTING.md "Property-based testovi intervala" — SVAKI navedeni slucaj, jedan po jedan.
 * plan.md "Radno vrijeme i zatvaranja": DST prelaz je poznat rizik i MORA biti pokriven ovim
 * testovima, ne rucnom provjerom.
 */
final class IntervalPropertyTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * Dezurna smjena 22:00-02:00 (ADR-0010) mora se u bazi cuvati/citati kao JEDAN neprekinut
     * tstzrange koji prelazi datumsku granicu — "otvoreno"/pokriveno u 01:00 mora biti true.
     */
    public function test_duty_shift_spanning_midnight_is_a_single_continuous_interval_after_db_roundtrip(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, ['emergency_capable' => true]);

        app(TenantContext::class)->set($organization->id);

        $start = CarbonImmutable::parse('2026-03-10 22:00:00', 'Europe/Sarajevo');
        $end = CarbonImmutable::parse('2026-03-11 02:00:00', 'Europe/Sarajevo');

        $shift = EmergencyDutyShift::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($start, $end),
            'walk_in_only' => false,
            'published' => true,
        ]);

        $fresh = EmergencyDutyShift::query()->findOrFail($shift->id);
        $midnightPlusOneHour = CarbonImmutable::parse('2026-03-11 01:00:00', 'Europe/Sarajevo');

        $this->assertTrue(
            IntervalSet::of($fresh->slot)->containsInstant($midnightPlusOneHour),
            'Dezurna smjena preko ponoci mora nakon DB round-trip-a i dalje pokrivati trenutak 01:00 sljedeceg dana.',
        );
        $this->assertCount(1, IntervalSet::of($fresh->slot)->ranges(), 'Smjena preko ponoci je JEDAN interval, ne dva odvojena dana.');
    }

    /**
     * Prelaz na ljetnje racunanje vremena (Europe/Sarajevo, zadnja nedjelja marta): 02:00-03:00
     * lokalnog vremena NE POSTOJI (sat se pomjeri na 03:00). Radno vrijeme "08:00-16:00" na taj
     * dan se ipak mora ispravno izracunati (ne postoji unutar tog raspona sat koji nedostaje), i
     * sistem se ne smije srusiti niti proizvesti nevalidan tstzrange za taj dan.
     */
    public function test_spring_forward_dst_transition_does_not_crash_and_produces_valid_range(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        // 2026-03-29 je zadnja nedjelja marta 2026 — DST prelaz u Europe/Sarajevo (CET -> CEST).
        $dstDate = CarbonImmutable::parse('2026-03-29 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(0, $dstDate->dayOfWeek, 'Test pretpostavka: 2026-03-29 mora biti nedjelja.');

        $this->makeOpeningHours($location, weekday: 0, opensAt: '08:00:00', closesAt: '16:00:00');

        $resolver = new OpeningHoursResolver;
        $rangeStart = $dstDate->startOfDay();
        $rangeEnd = $dstDate->addDay();

        $result = $resolver->resolve($location, $rangeStart, $rangeEnd);

        $this->assertFalse($result->isEmpty(), 'Radno vrijeme na dan DST prelaza ne smije nestati.');

        $ranges = $result->ranges();
        $this->assertCount(1, $ranges);
        $this->assertNotNull($ranges[0]->start);
        $this->assertNotNull($ranges[0]->end);
        $this->assertTrue($ranges[0]->start->lessThan($ranges[0]->end), 'Interval mora ostati validan (start < end) i na dan DST prelaza.');
    }

    /**
     * Prelaz na zimsko racunanje vremena (zadnja nedjelja oktobra): sat 02:00-03:00 se ponavlja
     * (dupli sat). Radno vrijeme 08:00-16:00 i dalje mora trajati TACNO 8 sati kad se izracuna kao
     * apsolutni (UTC) interval preko civilnog vremena — DST dupli sat ne smije pogresno preracunati
     * trajanje intervala koji ga NE sadrzi (08-16 je poslije podneva, van dupliranog sata u 2h).
     */
    public function test_fall_back_dst_transition_does_not_corrupt_duration_of_unrelated_interval(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        // 2026-10-25 je zadnja nedjelja oktobra 2026 — DST povratak u Europe/Sarajevo (CEST -> CET).
        $dstDate = CarbonImmutable::parse('2026-10-25 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(0, $dstDate->dayOfWeek, 'Test pretpostavka: 2026-10-25 mora biti nedjelja.');

        $this->makeOpeningHours($location, weekday: 0, opensAt: '08:00:00', closesAt: '16:00:00');

        $resolver = new OpeningHoursResolver;
        $result = $resolver->resolve($location, $dstDate->startOfDay(), $dstDate->addDay());

        $ranges = $result->ranges();
        $this->assertCount(1, $ranges);
        $this->assertNotNull($ranges[0]->start);
        $this->assertNotNull($ranges[0]->end);
        $this->assertSame(
            480,
            (int) $ranges[0]->start->diffInMinutes($ranges[0]->end),
            'Radno vrijeme 08-16 (8h = 480 min) ne smije biti poremeceno duplim satom istog dana (koji je prije 08:00).',
        );
    }

    /**
     * ADR-0011 / AVAILABILITY-CLOSURES.md "Reschedule workflow": zatvaranje koje pogadja
     * POTVRDJEN termin se nikad ne objavljuje tiho — mora se prvo prikazati kao "impacted" i
     * objavljivanje mora pucati dok god postoji nerijesen pogodjen termin.
     */
    public function test_closure_starting_mid_confirmed_appointment_blocks_publish_until_resolved(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $appointmentStart = CarbonImmutable::parse('2026-05-04 10:00:00', 'UTC');
        $appointmentEnd = $appointmentStart->addMinutes(30);

        $appointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($appointmentStart, $appointmentEnd),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Zatvaranje pocinje USRED termina (10:15), ne na njegovom pocetku.
        $closure = LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'renovation',
            'period' => new TimeRange($appointmentStart->addMinutes(15), $appointmentStart->addDay()),
            'published' => false,
        ]);

        $analyzer = new ClosureImpactAnalyzer;
        $impacted = $analyzer->impactedAppointments($closure);

        $this->assertCount(1, $impacted);
        $firstImpacted = $impacted->first();
        $this->assertNotNull($firstImpacted);
        $this->assertSame($appointment->id, $firstImpacted->id);

        $service = new ClosureService($analyzer);

        try {
            $service->publish($closure);
            $this->fail('publish() je morao baciti UnresolvedAppointmentImpactException.');
        } catch (UnresolvedAppointmentImpactException $e) {
            $this->assertCount(1, $e->impactedAppointments);
        }

        $freshClosure = $closure->fresh();
        $freshAppointment = $appointment->fresh();
        $this->assertNotNull($freshClosure);
        $this->assertNotNull($freshAppointment);
        $this->assertFalse($freshClosure->published, 'Zatvaranje se ne smije objaviti dok pogodjeni termin nije rijesen.');
        $this->assertSame(AppointmentStatus::Confirmed, $freshAppointment->status, 'Termin NIKAD ne smije biti tiho otkazan.');
    }

    /**
     * AVAILABILITY-CLOSURES.md "Edge case-ovi": odsustvo duze od trajanja angazmana se SKRACUJE
     * na kraj angazmana (odabrano ponasanje, vidi AbsenceService), uz eksplicitno upozorenje
     * ($clipped), ne tihim produzavanjem van angazmana.
     */
    public function test_absence_longer_than_engagement_is_clipped_to_engagement_end_with_warning(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $provider = $this->makeProvider();
        $engagementEnd = CarbonImmutable::parse('2026-06-15');
        $engagement = $this->makeEngagement($provider, $organization, $location, [
            'starts_on' => '2026-01-01',
            'ends_on' => $engagementEnd->toDateString(),
        ]);

        $requestedSlot = new TimeRange(
            CarbonImmutable::parse('2026-06-01 00:00:00', 'UTC'),
            CarbonImmutable::parse('2026-07-01 00:00:00', 'UTC'), // ide MJESEC DANA nakon kraja angazmana
        );

        $service = new AbsenceService;
        $result = $service->createWithinEngagement($engagement, [
            'absence_type' => 'sick',
            'slot' => $requestedSlot,
            'visibility' => 'busy_mask_only',
        ]);

        $this->assertTrue($result['clipped'], 'Odsustvo duze od angazmana mora biti oznaceno kao skraceno, ne tiho produzeno.');

        $expectedEnd = CarbonImmutable::parse($engagementEnd->toDateString().' 00:00:00', 'UTC')->addDay();
        $this->assertNotNull($result['absence']->slot->end);
        $this->assertNotNull($result['absence']->slot->start);
        $this->assertNotNull($requestedSlot->start);
        $this->assertTrue($result['absence']->slot->end->equalTo($expectedEnd));
        $this->assertTrue($result['absence']->slot->start->equalTo($requestedSlot->start));
    }

    /**
     * Dva termina koja dijele isti resurs u istoj sekundi: konkurentan insert nad
     * appointment_resources — samo jedan uspije, drugi puca na EXCLUDE USING gist (23P01).
     * Testirano SEKVENCIJALNO na nivou baze (drugi insert unutar iste, vec commitovane, transakcije
     * konteksta) — konkurentnost kroz stvarne paralelne konekcije je pokrivena posebno u
     * tests/Feature/Scheduling/BookingConcurrencyTest.
     */
    public function test_two_appointment_resources_sharing_same_resource_in_same_instant_violate_exclusion_constraint(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $resource = $this->makeChair($organization, $location);

        $slotStart = CarbonImmutable::parse('2026-04-01 10:00:00', 'UTC');
        $slotEnd = $slotStart->addMinutes(30);

        $appointmentA = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($slotStart, $slotEnd),
            'status' => AppointmentStatus::Confirmed,
        ]);
        $appointmentB = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($slotStart, $slotEnd),
            'status' => AppointmentStatus::Confirmed,
        ]);

        AppointmentResource::create([
            'appointment_id' => $appointmentA->id,
            'resource_id' => $resource->id,
            'slot' => new TimeRange($slotStart, $slotEnd),
            'active' => true,
        ]);

        try {
            AppointmentResource::create([
                'appointment_id' => $appointmentB->id,
                'resource_id' => $resource->id,
                'slot' => new TimeRange($slotStart, $slotEnd),
                'active' => true,
            ]);
            $this->fail('Drugi insert nad istim resursom u istom intervalu je morao pucati na EXCLUDE constraintu.');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->getCode(), 'Konflikt mora biti tacno exclusion_violation (23P01), ne neka druga greska.');
        }
    }

    /**
     * AVAILABILITY-CLOSURES.md "Edge case-ovi": buffer smanjuje efektivnu dostupnost UNUTAR radnog
     * vremena, ali ga NIKAD ne prosiruje izvan njega — servis sa buffer_after koji bi "gurnuo"
     * poslednji slot preko zatvaranja lokacije jednostavno gubi taj poslednji slot.
     */
    public function test_buffer_shrinks_availability_inside_opening_hours_but_never_extends_past_closing(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo'); // ponedjeljak
        $this->assertSame(1, $monday->dayOfWeek);

        // Radno vrijeme tacno 60 minuta: 08:00-09:00.
        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '09:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '09:00:00');
        $this->makeChair($organization, $location);

        // Usluga od 30 min sa buffer_after 40 min: efektivni prozor nakon shrinkEdges je
        // [08:00, 09:00 - 40min) = [08:00, 08:20) — dovoljno za TACNO jedan slot od 30 min? Ne —
        // 20 minuta je manje od 30, pa NIJEDAN slot ne smije biti ponudjen (umjesto "duh" slota
        // koji bi prekoracio zatvaranje kad bi mu se dodao buffer).
        $service = $this->makeService($organization, [
            'duration_min' => 30,
            'buffer_before_min' => 0,
            'buffer_after_min' => 40,
        ]);

        $engine = app(AvailabilityEngine::class);
        $slots = $engine->findSlots($service, $location, $monday, $monday->addDay());

        $this->assertSame(
            [],
            $slots,
            'Buffer ne smije prosiriti dostupnost izvan radnog vremena — kad shrinkEdges ne ostavi dovoljno prostora, slot se ne nudi.',
        );
    }

    /**
     * Termin koji bi presao granicu radnog dana (npr. pocinje 23:50, traje 30 min, a radno
     * vrijeme se zavrsava u 23:59:59) se NIKAD ne nudi kao "duh" slot koji izgleda dostupan ali
     * booking ne moze potvrditi — split() odbacuje svaki ostatak kraci od trazenog trajanja.
     */
    public function test_appointment_crossing_end_of_working_day_is_never_offered_as_a_slot(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-08 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(1, $monday->dayOfWeek);

        // Radno vrijeme skoro do ponoci: 23:00-23:59:59 (CHECK opens_at < closes_at sprjecava
        // tacno 24:00, pa koristimo najkasniju moguću vrijednost tipa `time`).
        $this->makeOpeningHours($location, weekday: 1, opensAt: '23:00:00', closesAt: '23:59:59');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '23:00:00', endsAt: '23:59:59');
        $this->makeChair($organization, $location);

        // 30-minutni termin se ne moze uklopiti dva puta u manje od 60 min (23:00-23:59:59 je
        // 59:59 min) — drugi/zadnji komad bi zahtijevao da produzi preko 23:59:59, sto split()
        // odbacuje.
        $service = $this->makeService($organization, ['duration_min' => 30]);

        $engine = app(AvailabilityEngine::class);
        $slots = $engine->findSlots($service, $location, $monday, $monday->addDay());

        foreach ($slots as $slot) {
            $this->assertTrue(
                $slot->end->lessThanOrEqualTo(CarbonImmutable::parse('2026-06-08 23:59:59', 'Europe/Sarajevo')),
                'Nijedan ponudjen slot ne smije preci granicu radnog dana lokacije.',
            );
        }

        // Tacno jedan puni 30-minutni komad staje (23:00-23:30); drugi bi trazio do 24:00:00 sto
        // prelazi 23:59:59 granicu, pa se odbacuje — ovim dokazujemo da se "ostatak" NE nudi kao
        // duh-slot.
        $this->assertCount(1, $slots);
    }
}

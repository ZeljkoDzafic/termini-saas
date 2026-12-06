<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Availability\AppointmentImpactResolution;
use App\Domain\Availability\RescheduleWorkflow;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\RecallReminderService;
use App\Enums\AppointmentStatus;
use App\Enums\WaitlistStatus;
use App\Models\LocationClosure;
use App\Models\PatientIdentity;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1203 / AVAILABILITY-CLOSURES.md "Interakcija sa waitlist i recall funkcijama": recall
 * podsjetnik koji pada unutar objavljenog zatvaranja se pomjera na prvi radni dan nakon
 * zatvaranja ("radni dan" = dan sa location_opening_hours redom, NE hardkodovan pon-pet),
 * a pacijent otkazan zbog zatvaranja po zelji zavrsava na listi cekanja iste usluge.
 *
 * Fikstura namjerno definise radno vrijeme SAMO za ponedjeljak i srijedu: da servis hardkoduje
 * pon-pet, prvi test bi vratio cetvrtak/petak umjesto ponedjeljka i pao.
 */
final class RecallReminderTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_recall_inside_published_closure_moves_to_first_working_day_after_closure(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        // Radno vrijeme samo ponedjeljkom (1) i srijedom (3).
        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '16:00:00');
        $this->makeOpeningHours($location, weekday: 3, opensAt: '08:00:00', closesAt: '16:00:00');

        // Objavljeno zatvaranje koje blokira booking: pon 01.06. 00:00 do subote 06.06. 00:00.
        LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'annual_leave',
            'period' => new TimeRange(
                CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo'),
                CarbonImmutable::parse('2026-06-06 00:00:00', 'Europe/Sarajevo'),
            ),
            'blocks_booking' => true,
            'published' => true,
        ]);

        // Recall pada u srijedu 03.06. — unutar zatvaranja.
        $desired = CarbonImmutable::parse('2026-06-03 09:00:00', 'Europe/Sarajevo');

        $effective = app(RecallReminderService::class)->effectiveRecallDate($desired, $location);

        // Prvi dan nakon zatvaranja sa radnim vremenom: subota (06.06.) i nedjelja (07.06.) nemaju
        // location_opening_hours red, pa je ispravan rezultat ponedjeljak 08.06.
        $this->assertSame('2026-06-08', $effective->toDateString(), 'Recall se mora pomjeriti na prvi dan sa radnim vremenom nakon zatvaranja.');
        $this->assertSame('Europe/Sarajevo', $effective->timezoneName, 'Efektivan datum mora biti u timezone-u lokacije.');
    }

    public function test_recall_outside_closure_is_not_moved(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '16:00:00');
        $this->makeOpeningHours($location, weekday: 3, opensAt: '08:00:00', closesAt: '16:00:00');

        LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'annual_leave',
            'period' => new TimeRange(
                CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo'),
                CarbonImmutable::parse('2026-06-06 00:00:00', 'Europe/Sarajevo'),
            ),
            'blocks_booking' => true,
            'published' => true,
        ]);

        // Srijeda 10.06. je poslije zatvaranja — recall ostaje netaknut.
        $desired = CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Sarajevo');

        $effective = app(RecallReminderService::class)->effectiveRecallDate($desired, $location);

        $this->assertSame('2026-06-10', $effective->toDateString(), 'Recall van zatvaranja se ne smije pomjerati.');
    }

    public function test_draft_closure_does_not_move_recall(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '16:00:00');
        $this->makeOpeningHours($location, weekday: 3, opensAt: '08:00:00', closesAt: '16:00:00');

        // Isto zatvaranje kao u prvom testu, ali DRAFT: ne prikazuje se javno i ne blokira booking
        // dok se ne objavi (AVAILABILITY-CLOSURES.md, status draft/published).
        LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'annual_leave',
            'period' => new TimeRange(
                CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo'),
                CarbonImmutable::parse('2026-06-06 00:00:00', 'Europe/Sarajevo'),
            ),
            'blocks_booking' => true,
            'published' => false,
        ]);

        $desired = CarbonImmutable::parse('2026-06-03 09:00:00', 'Europe/Sarajevo');

        $effective = app(RecallReminderService::class)->effectiveRecallDate($desired, $location);

        $this->assertSame('2026-06-03', $effective->toDateString(), 'Neobjavljeno (draft) zatvaranje ne smije pomjerati recall.');
    }

    public function test_patient_cancelled_due_to_closure_joins_waitlist_for_same_service(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');
        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization);

        $patientIdentity = PatientIdentity::create([]);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $appointment = app(BookingService::class)->confirm(
            $service,
            $location,
            $engagement,
            $start,
            $start->addMinutes(30),
            patientIdentityId: $patientIdentity->id,
        );

        // "Otkazan zbog zatvaranja" ide ISKLJUCIVO kroz RescheduleWorkflow (AGENTS.md pravilo #9:
        // zatvaranje nikad tiho ne otkazuje) — staff eksplicitno bira CancelWithNotice.
        $cancelled = app(RescheduleWorkflow::class)->resolve($appointment, AppointmentImpactResolution::CancelWithNotice);
        $this->assertSame(AppointmentStatus::Cancelled, $cancelled->status);

        $entry = app(RecallReminderService::class)->joinWaitlistAfterClosureCancellation($cancelled);

        $this->assertSame(WaitlistStatus::Waiting, $entry->status, 'Pacijent otkazan zbog zatvaranja mora uci u red cekanja statusom waiting.');
        $this->assertSame($service->id, $entry->service_id, 'Waitlist upis mora biti za ISTU uslugu otkazanog termina.');
        $this->assertSame($location->id, $entry->location_id, 'Waitlist upis mora ostati na istoj lokaciji.');
        $this->assertSame($patientIdentity->id, $entry->patient_identity_id);
        $this->assertSame($organization->id, $entry->organization_id);

        // "Isti stomatolog": waitlist_entries NEMA provider kolonu (db/schema.sql sekcija 06), pa
        // se preferencija stomatologa ne moze persistovati bez migracije (van dosega T1203 — vidi
        // napomenu u RecallReminderService). Ista usluga + lokacija su najuza garancija koju sema
        // danas dozvoljava; termin i dalje nosi provider_id kao izvor te preferencije.
        $this->assertSame($provider->id, $cancelled->provider_id);
    }
}

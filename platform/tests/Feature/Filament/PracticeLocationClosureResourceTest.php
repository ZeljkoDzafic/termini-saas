<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\LocationClosures\Pages\CreateLocationClosure;
use App\Filament\Practice\Resources\LocationClosures\Pages\ListLocationClosures;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T1003 — Filament "Practice" panel resurs za zatvaranja
 * (App\Filament\Practice\Resources\LocationClosures\LocationClosureResource), na vrh već
 * testirane App\Domain\Availability\ClosureService (vidi
 * tests/Feature/Availability/IntervalPropertyTest::test_closure_starting_mid_confirmed_appointment_blocks_publish_until_resolved
 * za istu scenariju konstruisanu direktno kroz servis).
 *
 * Isti obrazac kao PracticeLocationResourceTest: Livewire::test() ne prolazi kroz HTTP kernel, pa
 * se tenant/auth kontekst postavlja ručno.
 *
 * Dokazuje:
 *   (a) Ustav pravilo #9 (AGENTS.md) kroz Filament sloj — "Objavi" tabelarna akcija na zatvaranju
 *       koje pogađa potvrđen termin bez donesene odluke MORA biti vidljivo odbijena (notifikacija),
 *       zatvaranje ostaje neobjavljeno i pogođeni termin ostaje potvrđen (nikad tih 500, nikad
 *       tiho otkazan termin);
 *   (b) korisnik sa AKTIVNIM owner_admin članstvom u organizaciji A vidi sopstveno zatvaranje kroz
 *       ListLocationClosures ali NE zatvaranje organizacije B — tenant izolacija kroz Filament
 *       resurs/tabelu;
 *   (c) kreiranje kroz CreateLocationClosure sastavlja virtuelna polja (period_start/period_end,
 *       public_message_{jezik}) u stvarne kolone (period, public_message) i upisuje
 *       organization_id iz TenantContext.
 */
final class PracticeLocationClosureResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_publishing_closure_with_unresolved_impacted_appointment_is_rejected_visibly_and_does_not_publish(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija '.Str::random(4));

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $appointmentStart = CarbonImmutable::parse('2026-09-04 10:00:00', 'UTC');
        $appointmentEnd = $appointmentStart->addMinutes(30);

        $appointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($appointmentStart, $appointmentEnd),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Zatvaranje pocinje USRED termina (10:15), isti obrazac kao IntervalPropertyTest.
        $closure = LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'renovation',
            'period' => new TimeRange($appointmentStart->addMinutes(15), $appointmentStart->addDay()),
            'published' => false,
        ]);

        Livewire::test(ListLocationClosures::class)
            ->callTableAction('togglePublished', $closure)
            ->assertNotified('Objava odbijena — nerazriješeni pogođeni termini');

        $freshClosure = $closure->fresh();
        $freshAppointment = $appointment->fresh();

        $this->assertNotNull($freshClosure);
        $this->assertNotNull($freshAppointment);
        $this->assertFalse($freshClosure->published, 'Zatvaranje se ne smije objaviti dok pogodjeni termin nije rijesen.');
        $this->assertSame(AppointmentStatus::Confirmed, $freshAppointment->status, 'Termin NIKAD ne smije biti tiho otkazan.');
    }

    public function test_owner_admin_sees_own_closure_but_not_other_organizations_closure(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $locationA = $this->createLocationFor($organizationA, 'Ordinacija A '.Str::random(4));
        $locationB = $this->createLocationFor($organizationB, 'Ordinacija B '.Str::random(4));

        $closureA = $this->createClosureFor($organizationA, $locationA);
        $closureB = $this->createClosureFor($organizationB, $locationB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListLocationClosures::class)
            ->assertCanSeeTableRecords([$closureA])
            ->assertCanNotSeeTableRecords([$closureB]);
    }

    public function test_creating_closure_composes_virtual_fields_into_period_and_public_message(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija '.Str::random(4));

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateLocationClosure::class)
            ->fillForm([
                'location_id' => $location->id,
                'closure_type' => 'annual_leave',
                'blocks_booking' => true,
                'period_start' => '2026-08-01 00:00:00',
                'period_end' => '2026-08-15 00:00:00',
                'public_message_bs' => 'Zatvoreno zbog godišnjeg odmora.',
                'public_message_en' => 'Closed for annual leave.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('location_closures', [
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'annual_leave',
            'published' => false,
        ]);

        $created = LocationClosure::query()
            ->where('organization_id', $organization->id)
            ->where('location_id', $location->id)
            ->firstOrFail();

        // DateTimePicker unosi vrijeme u app timezone-u (Europe/Sarajevo, config('app.timezone')),
        // period se cita nazad u UTC (TstzRangeCast) — poredimo nakon konverzije u isti timezone.
        $this->assertSame('2026-08-01 00:00:00', $created->period->start?->setTimezone('Europe/Sarajevo')->toDateTimeString());
        $this->assertSame('2026-08-15 00:00:00', $created->period->end?->setTimezone('Europe/Sarajevo')->toDateTimeString());
        $this->assertSame('Zatvoreno zbog godišnjeg odmora.', $created->public_message['bs'] ?? null);
        $this->assertSame('Closed for annual leave.', $created->public_message['en'] ?? null);
    }

    private function createLocationFor(Organization $organization, string $name): Location
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Location => Location::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'timezone' => 'Europe/Sarajevo',
            ]),
        );
    }

    private function createClosureFor(Organization $organization, Location $location): LocationClosure
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): LocationClosure => LocationClosure::create([
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'closure_type' => 'other',
                'period' => new TimeRange(CarbonImmutable::parse('2026-09-01 00:00:00', 'UTC'), CarbonImmutable::parse('2026-09-02 00:00:00', 'UTC')),
                'published' => false,
            ]),
        );
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeOwnerAdmin(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);

        $user = User::create([
            'email' => 'owner-'.Str::random(8).'@example.test',
            'password_hash' => bcrypt('secret'),
            'locale' => 'bs',
        ]);

        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => Role::OwnerAdmin->value,
            'active_from' => now()->subDay()->toDateString(),
        ]);

        return [$organization, $user];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Availability\AbsenceService;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\ProviderAbsences\Pages\CreateProviderAbsence;
use App\Filament\Practice\Resources\ProviderAbsences\Pages\ListProviderAbsences;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\ProviderAbsence;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * tasks.md T1005 — Filament "Practice" panel resurs za odsustva stomatologa
 * (App\Filament\Practice\Resources\ProviderAbsences\ProviderAbsenceResource), na vrh već
 * testirane App\Domain\Availability\AbsenceService (vidi
 * tests/Feature/Availability/IntervalPropertyTest::
 * test_absence_longer_than_engagement_is_clipped_to_engagement_end_with_warning za istu scenariju
 * konstruisanu direktno kroz servis).
 *
 * Isti obrazac kao PracticeLocationClosureResourceTest: Livewire::test() ne prolazi kroz HTTP
 * kernel, pa se tenant/auth kontekst postavlja ručno.
 *
 * Dokazuje:
 *   (a) kreiranje odsustva DUŽEG od trajanja angažmana kroz CreateProviderAbsence formu vidljivo
 *       upozorava osoblje (Filament notifikacija) i upisuje odsustvo skraćeno TAČNO na kraj
 *       angažmana, ne na traženi (duži) datum — AbsenceService::createWithinEngagement() se poziva
 *       kroz resurs, nikad zaobiđen bare Eloquent kreiranjem;
 *   (b) korisnik sa AKTIVNIM owner_admin članstvom u organizaciji A vidi sopstveno odsustvo kroz
 *       ListProviderAbsences ali NE odsustvo organizacije B — tenant izolacija kroz Filament
 *       resurs/tabelu (Ustav §3), ne samo kroz "goli" Eloquent upit.
 */
final class PracticeProviderAbsenceResourceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_creating_absence_longer_than_engagement_is_clipped_with_visible_warning(): void
    {
        // Fiksno "danas" prije kraja angazmana: forma nudi samo trenutno aktivne angazmane, pa je
        // test inace pucao cim kalendar predje 2026-09-15 (PX-08, spec 002).
        $this->travelTo(CarbonImmutable::parse('2026-08-01 09:00:00'));

        [$organization, $user] = $this->makeOwnerAdminUser();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $location = $this->makeLocation($organization);
        $provider = $this->makeProvider();
        $engagementEnd = CarbonImmutable::parse('2026-09-15');
        $engagement = $this->makeEngagement($provider, $organization, $location, [
            'starts_on' => '2026-01-01',
            'ends_on' => $engagementEnd->toDateString(),
        ]);

        Livewire::test(CreateProviderAbsence::class)
            ->fillForm([
                'provider_engagement_id' => $engagement->id,
                'absence_type' => 'sick',
                'visibility' => 'busy_mask_only',
                'slot_start' => '2026-09-01 00:00:00',
                'slot_end' => '2026-10-01 00:00:00', // mjesec dana nakon kraja angazmana
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Odsustvo je skraćeno na kraj angažmana');

        $created = ProviderAbsence::query()
            ->where('provider_id', $provider->id)
            ->where('organization_id', $organization->id)
            ->firstOrFail();

        $expectedEnd = CarbonImmutable::parse($engagementEnd->toDateString().' 00:00:00', 'UTC')->addDay();

        $this->assertNotNull($created->slot->start);
        $this->assertNotNull($created->slot->end);
        $this->assertTrue(
            // CreateProviderAbsence parsira slot_start/slot_end u APLIKACIONOJ (Europe/Sarajevo)
            // vremenskoj zoni (isti obrazac kao CreateEmergencyDutyShift/CreateLocationClosure, bez
            // eksplicitnog "UTC" argumenta) — zato se ovdje porede u istoj, ne u UTC, zoni.
            $created->slot->start->equalTo(CarbonImmutable::parse('2026-09-01 00:00:00')),
            'Pocetak odsustva se ne smije mijenjati skracivanjem.',
        );
        $this->assertTrue(
            $created->slot->end->equalTo($expectedEnd),
            'Odsustvo mora biti skraceno na kraj angazmana, ne na trazeni (duzi) datum.',
        );
    }

    public function test_owner_admin_sees_own_absence_but_not_other_organizations_absence(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdminUser();
        [$organizationB] = $this->makeOwnerAdminUser();

        $absenceA = app(TenantContext::class)->runFor(
            $organizationA->id,
            fn (): ProviderAbsence => $this->createAbsenceFor($organizationA),
        );
        $absenceB = app(TenantContext::class)->runFor(
            $organizationB->id,
            fn (): ProviderAbsence => $this->createAbsenceFor($organizationB),
        );

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListProviderAbsences::class)
            ->assertCanSeeTableRecords([$absenceA])
            ->assertCanNotSeeTableRecords([$absenceB]);
    }

    private function createAbsenceFor(Organization $organization): ProviderAbsence
    {
        $location = $this->makeLocation($organization);
        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);

        $result = app(AbsenceService::class)->createWithinEngagement($engagement, [
            'absence_type' => 'annual_leave',
            'slot' => new TimeRange(
                CarbonImmutable::parse('2026-09-01 00:00:00', 'UTC'),
                CarbonImmutable::parse('2026-09-05 00:00:00', 'UTC'),
            ),
            'visibility' => 'busy_mask_only',
        ]);

        return $result['absence'];
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeOwnerAdminUser(): array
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

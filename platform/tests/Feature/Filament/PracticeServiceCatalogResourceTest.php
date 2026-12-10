<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\BookingMode;
use App\Filament\Practice\Resources\Services\Pages\CreateService;
use App\Filament\Practice\Resources\Services\Pages\ListServices;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Service;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T301 — Filament "Practice" panel resurs za katalog usluga
 * (App\Filament\Practice\Resources\Services\ServiceResource).
 *
 * Livewire::test() ne prolazi kroz HTTP kernel/middleware pipeline (ResolveTenant, RequireTenant) —
 * pa se tenant/auth kontekst ovdje postavlja rucno, isti obrazac kao
 * tests/Feature/Filament/PracticeLocationResourceTest.php. Stvarno se izvrsava
 * ServiceResource/ListServices/CreateService Livewire komponenta, njena Filament tabela/forma i
 * Gate::allows('viewAny'|'create', ...) preko App\Policies\ServicePolicy — ne rucni Eloquent upit.
 *
 * Dokazuje:
 *   (a) korisnik sa AKTIVNIM owner_admin clanstvom u organizaciji A vidi sopstvenu uslugu kroz
 *       ListServices;
 *   (b) ISTI korisnik ne vidi uslugu organizacije B kroz ListServices — tenant izolacija kroz
 *       Filament resurs/tabelu (Ustav §3), ne samo kroz "goli" Eloquent upit;
 *   (c) kreiranje usluge kroz CreateService formu upisuje tacan booking_mode i
 *       emergency_reserve_slots_per_day u bazu (round-trip kroz formu, tasks.md T301 acceptance).
 */
final class PracticeServiceCatalogResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_service_but_not_other_organizations_service(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $serviceA = $this->createServiceFor($organizationA, 'Plombiranje '.Str::random(4));
        $serviceB = $this->createServiceFor($organizationB, 'Cišćenje kamenca '.Str::random(4));

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListServices::class)
            ->assertCanSeeTableRecords([$serviceA])
            ->assertCanNotSeeTableRecords([$serviceB]);
    }

    /**
     * tasks.md T301 acceptance: booking_mode IN ('direct','indirect','staff_only') i
     * emergency_reserve_slots_per_day moraju se ispravno upisati kroz formu.
     */
    public function test_creating_service_round_trips_booking_mode_and_emergency_reserve_slots(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateService::class)
            ->fillForm([
                'name' => 'Hitna intervencija',
                'category' => 'Urgentno',
                'booking_mode' => BookingMode::Indirect->value,
                'duration_min' => 30,
                'buffer_before_min' => 5,
                'buffer_after_min' => 10,
                'public' => true,
                'emergency' => true,
                'emergency_reserve_slots_per_day' => 3,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('services', [
            'organization_id' => $organization->id,
            'name' => 'Hitna intervencija',
            'booking_mode' => BookingMode::Indirect->value,
            'duration_min' => 30,
            'buffer_before_min' => 5,
            'buffer_after_min' => 10,
            'emergency' => true,
            'emergency_reserve_slots_per_day' => 3,
        ]);
    }

    public function test_service_color_round_trips_and_rejects_invalid_value(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $base = ['category' => 'Frizura', 'booking_mode' => BookingMode::Direct->value, 'duration_min' => 30, 'buffer_before_min' => 0, 'buffer_after_min' => 0, 'public' => true];

        Livewire::test(CreateService::class)
            ->fillForm($base + ['name' => 'Obojena usluga', 'color' => '#ff5a36'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('services', ['organization_id' => $organization->id, 'name' => 'Obojena usluga', 'color' => '#ff5a36']);

        Livewire::test(CreateService::class)
            ->fillForm($base + ['name' => 'Kriva boja', 'color' => 'crvena'])
            ->call('create')
            ->assertHasFormErrors(['color']);
    }

    private function createServiceFor(Organization $organization, string $name): Service
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Service => Service::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'category' => 'Opšta stomatologija',
                'duration_min' => 20,
                'booking_mode' => BookingMode::Direct->value,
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

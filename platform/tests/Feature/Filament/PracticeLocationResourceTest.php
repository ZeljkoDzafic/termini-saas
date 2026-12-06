<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\Locations\Pages\CreateLocation;
use App\Filament\Practice\Resources\Locations\Pages\ListLocations;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T101 — Filament "Practice" panel resurs za lokacije
 * (App\Filament\Practice\Resources\Locations\LocationResource).
 *
 * Livewire::test() ne prolazi kroz HTTP kernel/middleware pipeline (ResolveTenant, RequireTenant,
 * Filament\Http\Middleware\Authenticate) — pa se tenant/auth kontekst ovdje postavlja rucno, isti
 * obrazac kao tests/Feature/Tenancy/TenantScopeTest. I dalje je ovo dokaz "kroz Filament sloj" a
 * ne samo "kroz Eloquent": stvarno se izvrsava LocationResource/ListLocations/CreateLocation
 * Livewire komponenta, njena Filament tabela/forma i Gate::allows('viewAny'|'create', ...) preko
 * App\Policies\LocationPolicy — ne rucni Eloquent upit.
 *
 * Napomena (ažurirano): App\Models\User sad implementira Filament\Models\Contracts\FilamentUser
 * (vidi tests/Feature/Authentication/StaffLoginTest.php), pa pun HTTP zahtjev više nije blokiran
 * tom provjerom. Ovaj test i dalje koristi Livewire::test() jer je bio napisan prije te ispravke i
 * i dalje validno dokazuje resurs/policy/tabelu — nije potreban prepis samo zbog toga.
 *
 * Dokazuje:
 *   (a) korisnik sa AKTIVNIM owner_admin clanstvom u organizaciji A vidi sopstvenu lokaciju kroz
 *       ListLocations i moze kreirati novu kroz CreateLocation;
 *   (b) ISTI korisnik ne vidi lokaciju organizacije B kroz ListLocations — tenant izolacija kroz
 *       Filament resurs/tabelu, ne samo kroz "goli" Eloquent upit (TenantScopeTest to vec dokazuje
 *       na Eloquent nivou);
 *   (c) kreiranje lokacije upisuje red u access_audit_logs (action "location.created") preko
 *       ChangeAuditObserver.
 */
final class PracticeLocationResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_location_but_not_other_organizations_location(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $locationA = $this->createLocationFor($organizationA, 'Ordinacija Sarajevo '.Str::random(4));
        $locationB = $this->createLocationFor($organizationB, 'Ordinacija Banja Luka '.Str::random(4));

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListLocations::class)
            ->assertCanSeeTableRecords([$locationA])
            ->assertCanNotSeeTableRecords([$locationB]);
    }

    /**
     * Stvarno kreiranje ide preko Livewire komponente (Filament CreateRecord stranica) — audit
     * bafer flush-ujemo rucno jer App\Http\Middleware\AuditRequest ovdje nema zahtjev da ga
     * okonca (isto obrazlozenje kao u klasnom komentaru).
     */
    public function test_creating_location_persists_it_and_writes_audit_log(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateLocation::class)
            ->fillForm([
                'name' => 'Nova ordinacija',
                'timezone' => 'Europe/Sarajevo',
                'active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', [
            'organization_id' => $organization->id,
            'name' => 'Nova ordinacija',
        ]);

        app(AuditLogger::class)->flush();

        $this->assertDatabaseHas('access_audit_logs', [
            'action' => 'location.created',
            'resource_type' => 'locations',
            'acting_organization_id' => $organization->id,
            'actor_user_id' => $user->id,
            'result' => 'success',
        ]);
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

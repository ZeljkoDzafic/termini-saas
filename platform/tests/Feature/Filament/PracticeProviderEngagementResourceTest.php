<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\ProviderEngagements\Pages\CreateProviderEngagement;
use App\Filament\Practice\Resources\ProviderEngagements\Pages\ListProviderEngagements;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T102 — Filament "Practice" panel resurs za angažman stomatologa
 * (App\Filament\Practice\Resources\ProviderEngagements\ProviderEngagementResource).
 *
 * Isti obrazac kao PracticeLocationResourceTest: Livewire::test() ne prolazi kroz HTTP
 * kernel/middleware pipeline, pa se tenant/auth kontekst postavlja ručno, ali stvarno se
 * izvršava ProviderEngagementResource/ListProviderEngagements/CreateProviderEngagement Livewire
 * komponenta i njena Gate::allows('viewAny'|'create', ...) preko
 * App\Policies\ProviderEngagementPolicy — ne ručni Eloquent upit.
 *
 * Dokazuje:
 *   (a) korisnik sa AKTIVNIM owner_admin članstvom u organizaciji A vidi angažman SVOG
 *       stomatologa kroz ListProviderEngagements;
 *   (b) ISTI korisnik ne vidi angažman stomatologa organizacije B kroz ListProviderEngagements —
 *       tenant izolacija kroz Filament resurs/tabelu (Provider je globalan, ProviderEngagement
 *       tenant-owned — ovo dokazuje da izolacija radi na spoju ta dva);
 *   (c) kreiranje angažmana kroz CreateProviderEngagement upisuje organization_id iz
 *       TenantContext, NIKAD iz forme (forma ga uopšte i nema kao polje).
 */
final class PracticeProviderEngagementResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_organizations_engagement_but_not_other_organizations(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $providerA = $this->createProvider('Dr. Amina Hodžić');
        $providerB = $this->createProvider('Dr. Boris Kovač');

        $engagementA = $this->createEngagementFor($organizationA, $providerA);
        $engagementB = $this->createEngagementFor($organizationB, $providerB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListProviderEngagements::class)
            ->assertCanSeeTableRecords([$engagementA])
            ->assertCanNotSeeTableRecords([$engagementB]);
    }

    public function test_creating_provider_engagement_fills_organization_id_from_tenant_context(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $provider = $this->createProvider('Dr. Emina Softić');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProviderEngagement::class)
            ->fillForm([
                'provider_id' => $provider->id,
                'relationship_type' => 'employed',
                'role' => 'dentist',
                'starts_on' => now()->subMonth()->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_engagements', [
            'provider_id' => $provider->id,
            'organization_id' => $organization->id,
            'relationship_type' => 'employed',
            'role' => 'dentist',
        ]);
    }

    private function createProvider(string $displayName): Provider
    {
        return Provider::create([
            'display_name' => $displayName,
        ]);
    }

    private function createEngagementFor(Organization $organization, Provider $provider): ProviderEngagement
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ProviderEngagement => ProviderEngagement::create([
                'provider_id' => $provider->id,
                'organization_id' => $organization->id,
                'relationship_type' => 'employed',
                'role' => 'dentist',
                'starts_on' => now()->subYear()->toDateString(),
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

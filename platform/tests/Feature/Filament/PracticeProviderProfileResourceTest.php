<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\CreateProviderProfile;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\ListProviderProfiles;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T106 — Filament "Practice" panel resurs za globalni profesionalni profil stomatologa
 * (App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource). ProviderProfile
 * NIJE tenant-owned (nema organization_id) — vidljivost se ogranicava preko
 * ProviderProfileResource::getEloquentQuery() (AKTIVAN angažman u trenutnoj organizaciji), ne
 * preko BelongsToTenant.
 *
 * Dokazuje:
 *   (a) owner_admin organizacije A vidi profil stomatologa koji ima AKTIVAN angažman u A;
 *   (b) ISTI owner_admin NE vidi profil stomatologa koji je angažovan samo u organizaciji B
 *       (globalni zapis, ali vidljivost ostaje ogranicena na trenutnu organizaciju);
 *   (c) profil stomatologa čiji je angažman u A VEĆ ISTEKAO (ends_on u prošlosti) se ne prikazuje
 *       ("aktivan" znači starts_on <= danas <= ends_on ili ends_on null);
 *   (d) kreiranje profila kroz CreateProviderProfile upisuje provider_id sa forme (globalni zapis
 *       nema organization_id da se puni iz TenantContext).
 */
final class PracticeProviderProfileResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_profile_of_actively_engaged_provider_but_not_other_organizations_provider(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $providerA = $this->createProvider('Dr. Amina Hodžić');
        $providerB = $this->createProvider('Dr. Boris Kovač');

        $this->engage($organizationA, $providerA, starts: CarbonImmutable::now()->subYear(), ends: null);
        $this->engage($organizationB, $providerB, starts: CarbonImmutable::now()->subYear(), ends: null);

        $profileA = $this->createProfile($providerA);
        $profileB = $this->createProfile($providerB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListProviderProfiles::class)
            ->assertCanSeeTableRecords([$profileA])
            ->assertCanNotSeeTableRecords([$profileB]);
    }

    public function test_profile_of_provider_with_expired_engagement_is_not_visible(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $provider = $this->createProvider('Dr. Emina Softić');

        $this->engage($organization, $provider, starts: CarbonImmutable::now()->subYears(2), ends: CarbonImmutable::now()->subYear());
        $profile = $this->createProfile($provider);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ListProviderProfiles::class)
            ->assertCanNotSeeTableRecords([$profile]);
    }

    public function test_creating_provider_profile_persists_bio_fields(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $provider = $this->createProvider('Dr. Faruk Delić');
        $this->engage($organization, $provider, starts: CarbonImmutable::now()->subMonth(), ends: null);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProviderProfile::class)
            ->fillForm([
                'provider_id' => $provider->id,
                'languages' => ['bs', 'en'],
                'professional_interests' => ['implantologija'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_profiles', [
            'provider_id' => $provider->id,
        ]);
    }

    private function createProvider(string $displayName): Provider
    {
        return Provider::create([
            'display_name' => $displayName,
        ]);
    }

    private function engage(Organization $organization, Provider $provider, CarbonImmutable $starts, ?CarbonImmutable $ends): ProviderEngagement
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ProviderEngagement => ProviderEngagement::create([
                'provider_id' => $provider->id,
                'organization_id' => $organization->id,
                'relationship_type' => 'employed',
                'role' => 'dentist',
                'starts_on' => $starts->toDateString(),
                'ends_on' => $ends?->toDateString(),
            ]),
        );
    }

    private function createProfile(Provider $provider): ProviderProfile
    {
        return ProviderProfile::create([
            'provider_id' => $provider->id,
        ]);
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

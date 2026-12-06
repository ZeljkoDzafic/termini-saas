<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CredentialVisibility;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\CredentialType;
use App\Enums\VerificationStatus;
use App\Filament\Practice\Resources\ProviderCredentials\Pages\CreateProviderCredential;
use App\Filament\Practice\Resources\ProviderCredentials\Pages\EditProviderCredential;
use App\Filament\Practice\Resources\ProviderCredentials\Pages\ListProviderCredentials;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\ProviderEngagement;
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
 * tasks.md T108 — Filament "Practice" panel resurs za App\Models\ProviderCredential
 * (App\Filament\Practice\Resources\ProviderCredentials\ProviderCredentialResource), isti obrazac
 * kao PracticeProviderLanguageResourceTest.
 *
 * `provider_credentials` NEMA organization_id (Provider je globalni identitet) — ovi testovi zato
 * dokazuju:
 *
 *   (a) CRUD round-trip: tip/izdavač/datumi/status verifikacije uneseni kroz OVAJ Filament resurs
 *       stvarno završe u bazi (T108 acceptance) i daju se ažurirati kroz Edit stranicu;
 *   (b) End-to-end vezu sa pravilom javne vidljivosti: credential unesen kroz Filament sa
 *       `public = true` ali `verification_status = pending` NIJE javno vidljiv
 *       (App\Domain\Identity\CredentialVisibility — puna matrica pravila je u
 *       tests/Feature/Identity/ProviderCredentialVisibilityTest);
 *   (c) Tenant izolaciju kroz eksplicitni JOIN na provider_engagements, ne kroz BelongsToTenant:
 *       owner_admin organizacije B ne vidi kroz ListProviderCredentials ni credential stomatologa
 *       angazovanog SAMO u organizaciji A, ni credential stomatologa koji NEMA nikakav aktivan
 *       angazman nigdje na platformi (Ustav §3).
 */
final class PracticeProviderCredentialResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_creating_provider_credential_persists_type_issuer_dates_and_verification_status(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija Sarajevo '.Str::random(4));

        $provider = Provider::create(['display_name' => 'Dr. Certifikovani']);
        $this->engageProvider($organization, $location, $provider);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProviderCredential::class)
            ->fillForm([
                'provider_id' => $provider->id,
                'credential_type' => CredentialType::Membership->value,
                'title' => 'Clanstvo u Stomatoloskoj komori FBiH',
                'issuer' => 'Stomatoloska komora FBiH',
                'issued_on' => '2020-01-15',
                'expires_on' => '2030-01-15',
                'verification_status' => VerificationStatus::Pending->value,
                'public' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_credentials', [
            'provider_id' => $provider->id,
            'credential_type' => CredentialType::Membership->value,
            'title' => 'Clanstvo u Stomatoloskoj komori FBiH',
            'issuer' => 'Stomatoloska komora FBiH',
            'issued_on' => '2020-01-15',
            'expires_on' => '2030-01-15',
            'verification_status' => VerificationStatus::Pending->value,
            'public' => true,
        ]);

        // T108 acceptance vezan end-to-end: `public = true` BEZ verifikacije NE objavljuje
        // clanstvo — pravilo zivi u CredentialVisibility, ne u ovom resursu.
        $this->assertCount(0, app(CredentialVisibility::class)->publiclyVisibleFor($provider));
    }

    public function test_verifying_credential_through_edit_page_makes_public_credential_visible(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija Mostar '.Str::random(4));

        $provider = Provider::create(['display_name' => 'Dr. Verifikovani']);
        $this->engageProvider($organization, $location, $provider);
        $credential = $this->createCredentialFor($provider, public: true);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(EditProviderCredential::class, ['record' => $credential->getRouteKey()])
            ->fillForm([
                'verification_status' => VerificationStatus::Verified->value,
                'evidence_object_key' => 'evidence/credentials/'.$credential->id.'.pdf',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_credentials', [
            'id' => $credential->id,
            'verification_status' => VerificationStatus::Verified->value,
        ]);

        // Tek public = true I verified zajedno cine credential javno vidljivim.
        $visible = app(CredentialVisibility::class)->publiclyVisibleFor($provider);
        $this->assertCount(1, $visible);
        $this->assertSame($credential->id, $visible->first()?->id);
    }

    public function test_provider_credential_list_only_shows_providers_engaged_at_current_organization(): void
    {
        [$organizationA] = $this->makeOwnerAdmin();
        [$organizationB, $userB] = $this->makeOwnerAdmin();

        $locationA = $this->createLocationFor($organizationA, 'Ordinacija A '.Str::random(4));
        $locationB = $this->createLocationFor($organizationB, 'Ordinacija B '.Str::random(4));

        $providerEngagedAtA = Provider::create(['display_name' => 'Dr. Angazovan U A']);
        $this->engageProvider($organizationA, $locationA, $providerEngagedAtA);
        $credentialForA = $this->createCredentialFor($providerEngagedAtA);

        $providerEngagedAtB = Provider::create(['display_name' => 'Dr. Angazovan U B']);
        $this->engageProvider($organizationB, $locationB, $providerEngagedAtB);
        $credentialForB = $this->createCredentialFor($providerEngagedAtB);

        $providerWithNoEngagement = Provider::create(['display_name' => 'Dr. Bez Angazmana']);
        $credentialForUnengaged = $this->createCredentialFor($providerWithNoEngagement);

        $this->actingAs($userB);
        app(TenantContext::class)->set($organizationB->id);
        app(CurrentUserContext::class)->set($userB->id);

        Livewire::test(ListProviderCredentials::class)
            ->assertCanSeeTableRecords([$credentialForB])
            ->assertCanNotSeeTableRecords([$credentialForA, $credentialForUnengaged]);
    }

    private function createCredentialFor(Provider $provider, bool $public = false): ProviderCredential
    {
        return ProviderCredential::create([
            'provider_id' => $provider->id,
            'credential_type' => CredentialType::Certificate->value,
            'title' => 'Certifikat '.Str::random(6),
            'issuer' => 'Udruzenje '.Str::random(6),
            'verification_status' => VerificationStatus::Pending->value,
            'public' => $public,
        ]);
    }

    private function engageProvider(Organization $organization, Location $location, Provider $provider): ProviderEngagement
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ProviderEngagement => ProviderEngagement::create([
                'provider_id' => $provider->id,
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'relationship_type' => 'employee',
                'role' => 'dentist',
                'starts_on' => CarbonImmutable::now()->subYear(),
            ]),
        );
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

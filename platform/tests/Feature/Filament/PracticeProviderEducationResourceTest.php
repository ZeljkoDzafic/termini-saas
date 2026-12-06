<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\VerificationStatus;
use App\Filament\Practice\Resources\ProviderEducation\Pages\CreateProviderEducation;
use App\Filament\Practice\Resources\ProviderEducation\Pages\EditProviderEducation;
use App\Filament\Practice\Resources\ProviderEducation\Pages\ListProviderEducation;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEducation;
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
 * tasks.md T108 — Filament "Practice" panel resurs za App\Models\ProviderEducation
 * (App\Filament\Practice\Resources\ProviderEducation\ProviderEducationResource), isti obrazac
 * kao PracticeProviderLanguageResourceTest.
 *
 * `provider_education` NEMA organization_id (Provider je globalni identitet) — ovi testovi zato
 * dokazuju:
 *
 *   (a) CRUD round-trip: tip/ustanova/kvalifikacija/datumi/status verifikacije uneseni kroz OVAJ
 *       Filament resurs stvarno završe u bazi (T108 acceptance "provider_education čuva tip,
 *       ustanovu, datume i status verifikacije") i daju se ažurirati kroz Edit stranicu;
 *   (b) Tenant izolacija kroz eksplicitni JOIN na provider_engagements, ne kroz BelongsToTenant:
 *       owner_admin organizacije B ne vidi kroz ListProviderEducation ni obrazovanje stomatologa
 *       angazovanog SAMO u organizaciji A, ni obrazovanje stomatologa koji NEMA nikakav aktivan
 *       angazman nigdje na platformi (Ustav §3).
 */
final class PracticeProviderEducationResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_creating_provider_education_persists_type_institution_dates_and_verification_status(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija Sarajevo '.Str::random(4));

        $provider = Provider::create(['display_name' => 'Dr. Diplomirani']);
        $this->engageProvider($organization, $location, $provider);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProviderEducation::class)
            ->fillForm([
                'provider_id' => $provider->id,
                'education_type' => 'degree',
                'institution' => 'Stomatoloski fakultet Univerziteta u Sarajevu',
                'qualification' => 'Doktor dentalne medicine',
                'country_code' => 'BA',
                'started_on' => '2005-10-01',
                'completed_on' => '2011-07-15',
                'verification_status' => VerificationStatus::Pending->value,
                'display_order' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_education', [
            'provider_id' => $provider->id,
            'education_type' => 'degree',
            'institution' => 'Stomatoloski fakultet Univerziteta u Sarajevu',
            'qualification' => 'Doktor dentalne medicine',
            'country_code' => 'BA',
            'started_on' => '2005-10-01',
            'completed_on' => '2011-07-15',
            'verification_status' => VerificationStatus::Pending->value,
            'display_order' => 1,
        ]);
    }

    public function test_editing_provider_education_updates_verification_status(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija Tuzla '.Str::random(4));

        $provider = Provider::create(['display_name' => 'Dr. Specijalizant']);
        $this->engageProvider($organization, $location, $provider);
        $education = $this->createEducationFor($provider);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(EditProviderEducation::class, ['record' => $education->getRouteKey()])
            ->fillForm([
                'verification_status' => VerificationStatus::Verified->value,
                'evidence_object_key' => 'evidence/education/'.$education->id.'.pdf',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_education', [
            'id' => $education->id,
            'verification_status' => VerificationStatus::Verified->value,
            'evidence_object_key' => 'evidence/education/'.$education->id.'.pdf',
        ]);
    }

    public function test_provider_education_list_only_shows_providers_engaged_at_current_organization(): void
    {
        [$organizationA] = $this->makeOwnerAdmin();
        [$organizationB, $userB] = $this->makeOwnerAdmin();

        $locationA = $this->createLocationFor($organizationA, 'Ordinacija A '.Str::random(4));
        $locationB = $this->createLocationFor($organizationB, 'Ordinacija B '.Str::random(4));

        $providerEngagedAtA = Provider::create(['display_name' => 'Dr. Angazovan U A']);
        $this->engageProvider($organizationA, $locationA, $providerEngagedAtA);
        $educationForA = $this->createEducationFor($providerEngagedAtA);

        $providerEngagedAtB = Provider::create(['display_name' => 'Dr. Angazovan U B']);
        $this->engageProvider($organizationB, $locationB, $providerEngagedAtB);
        $educationForB = $this->createEducationFor($providerEngagedAtB);

        $providerWithNoEngagement = Provider::create(['display_name' => 'Dr. Bez Angazmana']);
        $educationForUnengaged = $this->createEducationFor($providerWithNoEngagement);

        $this->actingAs($userB);
        app(TenantContext::class)->set($organizationB->id);
        app(CurrentUserContext::class)->set($userB->id);

        Livewire::test(ListProviderEducation::class)
            ->assertCanSeeTableRecords([$educationForB])
            ->assertCanNotSeeTableRecords([$educationForA, $educationForUnengaged]);
    }

    private function createEducationFor(Provider $provider): ProviderEducation
    {
        return ProviderEducation::create([
            'provider_id' => $provider->id,
            'education_type' => 'degree',
            'institution' => 'Fakultet '.Str::random(6),
            'qualification' => 'Doktor dentalne medicine',
            'verification_status' => VerificationStatus::Pending->value,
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

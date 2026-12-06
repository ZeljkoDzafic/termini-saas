<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PublicProfileService;
use App\Domain\Identity\CurrentUserContext;
use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\SponsoredPlacementService;
use App\Enums\LanguageProficiency;
use App\Filament\Practice\Resources\ProviderLanguages\Pages\CreateProviderLanguage;
use App\Filament\Practice\Resources\ProviderLanguages\Pages\ListProviderLanguages;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderLanguage;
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
 * tasks.md T1101 (provider strana) — Filament "Practice" panel resurs za
 * App\Models\ProviderLanguage (App\Filament\Practice\Resources\ProviderLanguages\ProviderLanguageResource).
 *
 * `provider_languages` NEMA organization_id (Provider je globalni identitet) — ovi testovi zato
 * dokazuju dvije stvari koje App\Filament\Practice\Resources\LocationLanguages ekvivalent NIJE
 * morao dokazivati, jer je Location vec tenant-scoped preko BelongsToTenant:
 *
 *   (a) End-to-end: jezik unesen kroz OVAJ Filament resurs za stomatologa koji ima aktivan
 *       angazman u organizaciji A stvarno "otece" do vec testiranog javnog puta pretrage
 *       (App\Domain\Directory\Search\PublicProfileService::presentProviders(), dokazano u
 *       tests/Feature/Marketplace/PublicProfileTest.php) — ne samo da Filament CRUD upise red;
 *   (b) Tenant izolacija kroz eksplicitni JOIN na provider_engagements (App\Domain\Tenancy\
 *       EngagedProviderIds), ne kroz BelongsToTenant: owner_admin organizacije B ne vidi kroz
 *       ListProviderLanguages ni jezik stomatologa angazovanog SAMO u organizaciji A, ni jezik
 *       stomatologa koji NEMA nikakav aktivan angazman nigdje na platformi.
 */
final class PracticeProviderLanguageResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_creating_provider_language_flows_into_public_profile_search(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->createLocationFor($organization, 'Ordinacija Sarajevo '.Str::random(4), publicSlug: 'ordinacija-'.Str::random(8));

        $provider = Provider::create(['display_name' => 'Dr. Poliglota']);
        $this->engageProvider($organization, $location, $provider);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProviderLanguage::class)
            ->fillForm([
                'provider_id' => $provider->id,
                'language_code' => 'de',
                'proficiency' => LanguageProficiency::Fluent->value,
                'verified' => false,
                'public' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('provider_languages', [
            'provider_id' => $provider->id,
            'language_code' => 'de',
            'proficiency' => LanguageProficiency::Fluent->value,
            'public' => true,
        ]);

        $service = new PublicProfileService(
            new LocationOpeningHoursOpenNowResolver,
            new SponsoredPlacementService,
            new PricingDisplayService,
        );

        $publicSlug = $location->public_slug;
        $this->assertNotNull($publicSlug);
        $response = $service->findBySlug($publicSlug);

        $providers = $response['providers'];
        $this->assertIsArray($providers);
        $this->assertCount(1, $providers);
        $providerData = $providers[0];
        $this->assertIsArray($providerData);

        $languages = $providerData['languages'];
        $this->assertIsArray($languages);
        $this->assertCount(1, $languages);
        $language = $languages[0];
        $this->assertIsArray($language);
        $this->assertSame('de', $language['language_code']);
        $this->assertSame('fluent', $language['proficiency']);
        $label = $language['label'];
        $this->assertIsString($label);
        $this->assertStringContainsString('samodeklarisano', $label, 'Neverifikovan jezik mora biti oznacen kao samodeklarisan (T1103).');
    }

    public function test_provider_language_list_only_shows_providers_engaged_at_current_organization(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB, $userB] = $this->makeOwnerAdmin();

        $locationA = $this->createLocationFor($organizationA, 'Ordinacija A '.Str::random(4));
        $locationB = $this->createLocationFor($organizationB, 'Ordinacija B '.Str::random(4));

        $providerEngagedAtA = Provider::create(['display_name' => 'Dr. Angazovan U A']);
        $this->engageProvider($organizationA, $locationA, $providerEngagedAtA);
        $languageForA = $this->setProviderLanguage($providerEngagedAtA, 'fr');

        $providerEngagedAtB = Provider::create(['display_name' => 'Dr. Angazovan U B']);
        $this->engageProvider($organizationB, $locationB, $providerEngagedAtB);
        $languageForB = $this->setProviderLanguage($providerEngagedAtB, 'it');

        $providerWithNoEngagement = Provider::create(['display_name' => 'Dr. Bez Angazmana']);
        $languageForUnengaged = $this->setProviderLanguage($providerWithNoEngagement, 'es');

        $this->actingAs($userB);
        app(TenantContext::class)->set($organizationB->id);
        app(CurrentUserContext::class)->set($userB->id);

        Livewire::test(ListProviderLanguages::class)
            ->assertCanSeeTableRecords([$languageForB])
            ->assertCanNotSeeTableRecords([$languageForA, $languageForUnengaged]);
    }

    private function setProviderLanguage(Provider $provider, string $languageCode): ProviderLanguage
    {
        return ProviderLanguage::create([
            'provider_id' => $provider->id,
            'language_code' => $languageCode,
            'proficiency' => LanguageProficiency::Basic->value,
            'verified' => false,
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

    private function createLocationFor(Organization $organization, string $name, ?string $publicSlug = null): Location
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Location => Location::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'timezone' => 'Europe/Sarajevo',
                'public_listed' => $publicSlug !== null,
                'public_slug' => $publicSlug,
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

<?php

declare(strict_types=1);

namespace Tests\Feature\Marketplace;

use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PublicProfileService;
use App\Domain\Marketplace\ExpiredOrSuspendedLicenseException;
use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\PublicProfilePublisher;
use App\Domain\Marketplace\SearchIndexer;
use App\Domain\Marketplace\SponsoredPlacementService;
use App\Domain\Marketplace\UnverifiedProfileException;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderLicense;
use App\Models\ProviderProfile;
use App\Models\PublicProfile;
use App\Models\SponsoredCampaign;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T501/T505 (`spec.md` US-09) + T502 negativni test da indeks ne sadrzi klinicke podatke.
 */
final class PublicProfileTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unverified_profile_cannot_be_published(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);

        $profile = PublicProfile::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'published' => false,
        ]);

        $publisher = new PublicProfilePublisher;

        $this->expectException(UnverifiedProfileException::class);

        $publisher->publish($profile);
    }

    public function test_expired_license_stops_public_booking_and_publish(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);

        $profile = PublicProfile::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'published' => false,
            'verified_at' => now(),
        ]);

        $provider = Provider::create(['display_name' => 'Dr. Istekla Licenca']);
        $this->engageProvider($organization, $location, $provider);

        ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => 'enc',
            'license_number_hash' => 'hash',
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => 'verified',
            'expires_on' => CarbonImmutable::yesterday(),
        ]);

        $publisher = new PublicProfilePublisher;

        $this->assertFalse($publisher->locationAllowsPublicBooking($location->id), 'Istekla licenca mora zaustaviti javni booking (US-02A).');

        $this->expectException(ExpiredOrSuspendedLicenseException::class);

        $publisher->publish($profile);
    }

    public function test_suspended_license_stops_public_booking(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Suspendovan']);
        $this->engageProvider($organization, $location, $provider);

        ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => 'enc',
            'license_number_hash' => 'hash2',
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => 'suspended',
        ]);

        $publisher = new PublicProfilePublisher;

        $this->assertFalse($publisher->locationAllowsPublicBooking($location->id));
    }

    public function test_profile_with_verified_identity_and_active_license_can_be_published(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);

        $profile = PublicProfile::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'published' => false,
            'verified_at' => now(),
        ]);

        $provider = Provider::create(['display_name' => 'Dr. Validan']);
        $this->engageProvider($organization, $location, $provider);

        ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => 'enc',
            'license_number_hash' => 'hash3',
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => 'verified',
            'expires_on' => CarbonImmutable::now()->addYear(),
        ]);

        $publisher = new PublicProfilePublisher;
        $publisher->publish($profile);

        $profile->refresh();
        $this->assertTrue($profile->published);
    }

    public function test_internal_platform_only_fields_are_not_in_public_response(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: 'ordinacija-'.Str::random(6));

        $provider = Provider::create(['display_name' => 'Dr. Vidljivost']);
        $this->engageProvider($organization, $location, $provider);

        ProviderProfile::create([
            'provider_id' => $provider->id,
            'short_bio' => ['bs' => 'Kratka javna biografija.'],
            'full_bio' => ['bs' => 'Interna, jos neobjavljena puna biografija.'],
            'field_visibility' => ['full_bio' => 'internal_platform_only'],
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

        $this->assertArrayHasKey('short_bio', $providerData, 'public nivo polje mora biti prisutno.');
        $this->assertArrayNotHasKey('full_bio', $providerData, 'internal_platform_only polje NE SMIJE biti u javnom odgovoru.');
    }

    public function test_search_index_never_contains_clinical_tables_or_fields(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: 'ordinacija-index-'.Str::random(6));

        PublicProfile::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'published' => true,
            'verified_at' => now(),
            'headline' => ['bs' => 'Najbolja njega za vasu porodicu'],
        ]);

        $clinicalTables = [
            'encounters', 'clinical_notes', 'conditions', 'observations', 'medications',
            'procedures', 'tooth_events', 'treatment_plans', 'allergies', 'triage_assessments',
            'organization_patient_records', 'patient_identities', 'access_audit_logs',
        ];

        /** @var list<string> $executedSql */
        $executedSql = [];
        DB::listen(function (QueryExecuted $query) use (&$executedSql): void {
            $executedSql[] = $query->sql;
        });

        $entries = (new SearchIndexer)->buildIndex();

        foreach ($executedSql as $sql) {
            foreach ($clinicalTables as $table) {
                $this->assertStringNotContainsString($table, $sql, "SearchIndexer upit referencira klinicku/pacijentsku tabelu \"{$table}\": {$sql}");
            }
        }

        $this->assertNotEmpty($entries);

        $allowedKeys = ['location_id', 'name', 'city', 'public_slug', 'emergency_capable', 'headline', 'description', 'language_codes'];

        foreach ($entries as $entry) {
            $this->assertEmpty(array_diff(array_keys($entry), $allowedKeys), 'Indeksni zapis sadrzi neocekivano polje van bijele liste javnih polja.');
        }
    }

    public function test_sponsored_result_carries_disclosure_label(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, publicListed: true, publicSlug: 'ordinacija-sponz-'.Str::random(6));

        SponsoredCampaign::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'active' => true,
            'period' => new TimeRange(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addMonth()),
            'disclosure_label' => 'Sponsored',
        ]);

        $sponsoredPlacementService = new SponsoredPlacementService;
        $campaign = $sponsoredPlacementService->activeCampaignFor($location);

        $this->assertNotNull($campaign);
        $this->assertSame('Sponsored', $sponsoredPlacementService->disclosureLabel($campaign));

        $service = new PublicProfileService(
            new LocationOpeningHoursOpenNowResolver,
            $sponsoredPlacementService,
            new PricingDisplayService,
        );

        $publicSlug = $location->public_slug;
        $this->assertNotNull($publicSlug);
        $response = $service->findBySlug($publicSlug);

        $this->assertTrue($response['sponsored']);
        $this->assertSame('Sponsored', $response['sponsored_disclosure_label']);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija Marketplace '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Marketplace',
            'country_code' => 'BA',
        ]);
    }

    private function makeLocation(Organization $organization, bool $publicListed = false, ?string $publicSlug = null): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Marketplace',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => $publicListed,
            'public_slug' => $publicSlug,
        ]);
    }

    private function engageProvider(Organization $organization, Location $location, Provider $provider): ProviderEngagement
    {
        return ProviderEngagement::create([
            'provider_id' => $provider->id,
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'relationship_type' => 'employee',
            'starts_on' => CarbonImmutable::now()->subYear(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Languages\Iso6391Languages;
use App\Domain\Directory\Languages\LanguageVerificationService;
use App\Domain\Directory\Languages\Transliterator;
use App\Domain\Directory\Languages\UiLocale;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchResult;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Enums\LanguageProficiency;
use App\Models\Location;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderLanguage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use Tests\TestCase;

/**
 * T1101-T1104 / `spec.md` US-13 acceptance.
 */
final class LanguageTest extends TestCase
{
    use DatabaseTransactions;

    private const float BANJA_LUKA_LAT = 44.7722;

    private const float BANJA_LUKA_LNG = 17.1910;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_language_filter_returns_only_locations_that_speak_the_language(): void
    {
        $organization = $this->makeOrganization();

        $speaksGerman = $this->makeGeocodedLocation($organization, 'Govori njemacki');
        $this->addFullDayOpeningHours($speaksGerman);
        LocationLanguage::create([
            'organization_id' => $organization->id,
            'location_id' => $speaksGerman->id,
            'language_code' => 'de',
        ]);

        $onlyLocal = $this->makeGeocodedLocation($organization, 'Samo lokalni jezik');
        $this->addFullDayOpeningHours($onlyLocal);
        LocationLanguage::create([
            'organization_id' => $organization->id,
            'location_id' => $onlyLocal->id,
            'language_code' => 'bs',
        ]);

        $service = $this->makeSearchService();
        $page = $service->search(new PracticeSearchQuery(
            coordinates: new Coordinates(self::BANJA_LUKA_LAT, self::BANJA_LUKA_LNG),
            radiusKm: 20,
            language: 'de',
        ));

        $ids = array_map(static fn (PracticeSearchResult $r) => $r->locationId, $page->items);

        $this->assertContains($speaksGerman->id, $ids);
        $this->assertNotContains($onlyLocal->id, $ids);

        foreach ($page->items as $result) {
            $this->assertContains('de', $result->languageCodes, 'Badge jezika mora biti prisutan na kartici rezultata koji je prosao filter.');
        }
    }

    public function test_public_label_distinguishes_self_declared_from_verified(): void
    {
        $provider = Provider::create(['display_name' => 'Dr. Test']);

        $language = ProviderLanguage::create([
            'provider_id' => $provider->id,
            'language_code' => 'de',
            'proficiency' => LanguageProficiency::Fluent->value,
            'verified' => false,
        ]);

        $verificationService = new LanguageVerificationService;

        $selfDeclaredLabel = $verificationService->publicLabel($language);
        $this->assertStringContainsString('samodeklarisano', $selfDeclaredLabel);
        $this->assertStringNotContainsString('verifikovano)', $selfDeclaredLabel);

        $verificationService->verify($language, 'documents/goethe-certificate.pdf');
        $language->refresh();

        $verifiedLabel = $verificationService->publicLabel($language);
        $this->assertStringContainsString('verifikovano', $verifiedLabel);
        $this->assertStringNotContainsString('samodeklarisano', $verifiedLabel);
    }

    public function test_language_match_does_not_change_relevance_score(): void
    {
        $withLanguage = new PracticeSearchResult(
            locationId: 'a',
            name: 'A',
            publicSlug: 'a',
            city: 'Banja Luka',
            distanceKm: 5.0,
            ratingAverage: 4.5,
            reviewsCount: 10,
            acceptingNewPatients: true,
            emergencyCapable: false,
            openNow: true,
            languageCodes: ['de', 'en'],
            sponsored: false,
            sponsoredDisclosureLabel: null,
        );

        $withoutLanguage = new PracticeSearchResult(
            locationId: 'b',
            name: 'B',
            publicSlug: 'b',
            city: 'Banja Luka',
            distanceKm: 5.0,
            ratingAverage: 4.5,
            reviewsCount: 10,
            acceptingNewPatients: true,
            emergencyCapable: false,
            openNow: true,
            languageCodes: [],
            sponsored: false,
            sponsoredDisclosureLabel: null,
        );

        $service = $this->makeSearchService();
        $method = new ReflectionMethod($service, 'relevanceScore');
        $method->setAccessible(true);

        $scoreWith = $method->invoke($service, $withLanguage);
        $scoreWithout = $method->invoke($service, $withoutLanguage);

        $this->assertSame($scoreWith, $scoreWithout, 'Jezicko poklapanje ne smije mijenjati skor rangiranja (ADR-0012, jezik je filter, ne boost).');
    }

    public function test_transliteration_finds_same_result_regardless_of_script(): void
    {
        $transliterator = new Transliterator;

        $this->assertTrue($transliterator->equivalent('Živko', 'Живко'));
        $this->assertTrue($transliterator->equivalent('Banja Luka', 'Бања Лука'));

        $organization = $this->makeOrganization();
        $location = $this->makeGeocodedLocation($organization, 'Ordinacija BL', 'Banja Luka');
        $this->addFullDayOpeningHours($location);

        $service = $this->makeSearchService();

        $latinResult = $service->search(new PracticeSearchQuery(city: 'Banja Luka'));
        Cache::flush();
        $cyrillicResult = $service->search(new PracticeSearchQuery(city: 'Бања Лука'));

        $latinIds = array_map(static fn (PracticeSearchResult $r) => $r->locationId, $latinResult->items);
        $cyrillicIds = array_map(static fn (PracticeSearchResult $r) => $r->locationId, $cyrillicResult->items);

        $this->assertContains($location->id, $latinIds);
        $this->assertContains($location->id, $cyrillicIds, 'Cirilicni unos grada mora naci istu lokaciju kao latinicni.');
    }

    public function test_ui_locale_has_exactly_six_values_separate_from_spoken_language(): void
    {
        $values = UiLocale::values();

        $this->assertCount(6, $values);
        $this->assertSame(['bs', 'sr', 'hr', 'sl', 'mk', 'en'], $values);

        // Jezik usluge (Iso6391Languages) je puno siri skup i namjerno nezavisan od UiLocale
        // (ADR-0012) — npr. njemacki je validan jezik usluge, ali NIJE UI locale opcija.
        $this->assertNotContains('de', $values);
        $this->assertContains('de', Iso6391Languages::CODES);
    }

    private function makeSearchService(): PracticeSearchService
    {
        return new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makeGeocodedLocation(Organization $organization, string $name, string $city = 'Banja Luka'): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'city' => $city,
            'street' => 'Test ulica 1',
            'timezone' => 'Europe/Sarajevo',
            'latitude' => self::BANJA_LUKA_LAT,
            'longitude' => self::BANJA_LUKA_LNG,
            'geocode_status' => 'geocoded',
            'geocoded_at' => now(),
            'public_listed' => true,
        ]);
    }

    private function addFullDayOpeningHours(Location $location): void
    {
        for ($weekday = 0; $weekday <= 6; $weekday++) {
            LocationOpeningHour::create([
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'weekday' => $weekday,
                'opens_at' => '00:00:00',
                'closes_at' => '23:59:00',
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PublicProfileService;
use App\Domain\Identity\CurrentUserContext;
use App\Domain\Identity\FieldVisibility;
use App\Domain\Identity\PublicProviderProfileSerializer;
use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\SponsoredPlacementService;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\ViewProviderProfile;
use App\Filament\Practice\Resources\ProviderProfiles\Schemas\ProviderProfilePublicPreview;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderLicense;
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
 * T109 / FR-015 (`spec.md` US-02A, DENTIST-PROFILES.md "Privatnost i vidljivost") — dokazuje:
 *   1. polje označeno internal/practice/patient nivoom se NE pojavljuje u javnom izlazu;
 *   2. polje označeno `public` (ili bez unosa — default otvoren) SE pojavljuje;
 *   3. licencni podaci (broj licence, dokazni dokument) se STRUKTURNO nikad ne serijalizuju u
 *      javni odgovor — čak ni kad bi ih neko označio "public" u field_visibility (whitelist,
 *      ne blacklist), provjereno nad CIJELIM javnim odgovorom (rekurzivno po ključevima i
 *      str_contains nad json_encode);
 *   4. Filament "Javni pregled" (Pages\ViewProviderProfile) vraća ISTI sadržaj kao javna
 *      serijalizacija — isti PublicProviderProfileSerializer, ne kopija logike;
 *   5. nepoznata/neispravna vrijednost nivoa pada na internal (fail closed).
 */
final class ProviderProfileVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_internal_practice_and_patient_fields_are_not_in_public_output(): void
    {
        [$organization] = $this->makeOwnerAdmin();
        $location = $this->makePublicLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Vidljivost']);
        $this->engageProvider($organization, $location, $provider);

        ProviderProfile::create([
            'provider_id' => $provider->id,
            'short_bio' => ['bs' => 'Kratka javna biografija.'],
            'full_bio' => ['bs' => 'Interna puna biografija koja ne smije procuriti.'],
            'professional_interests' => ['endodoncija'],
            'public_links' => ['web' => 'https://example.test'],
            'field_visibility' => [
                'full_bio' => FieldVisibility::Internal->value,
                'professional_interests' => FieldVisibility::Practice->value,
                'public_links' => FieldVisibility::Patient->value,
            ],
        ]);

        // Direktno kroz serializer (jedan izvor istine)...
        $serialized = (new PublicProviderProfileSerializer)->serialize($provider->refresh());

        $this->assertArrayNotHasKey('full_bio', $serialized, 'internal_platform_only polje NE SMIJE u javni izlaz.');
        $this->assertArrayNotHasKey('professional_interests', $serialized, 'visible_to_practices polje NE SMIJE u ANONIMNI javni izlaz.');
        $this->assertArrayNotHasKey('public_links', $serialized, 'visible_to_patients polje NE SMIJE u ANONIMNI javni izlaz.');

        // ...i kroz cijeli javni put (PublicProfileService -> /public/practices/{slug}).
        $providerData = $this->publicProviderEntry($location);

        $this->assertArrayNotHasKey('full_bio', $providerData);
        $this->assertArrayNotHasKey('professional_interests', $providerData);
        $this->assertArrayNotHasKey('public_links', $providerData);
        $this->assertStringNotContainsString(
            'Interna puna biografija',
            (string) json_encode($this->publicResponse($location)),
            'Sadržaj internog polja ne smije postojati NIGDJE u javnom odgovoru.',
        );
    }

    public function test_public_field_appears_in_public_output(): void
    {
        [$organization] = $this->makeOwnerAdmin();
        $location = $this->makePublicLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Javni']);
        $this->engageProvider($organization, $location, $provider);

        ProviderProfile::create([
            'provider_id' => $provider->id,
            'short_bio' => ['bs' => 'Kratka javna biografija.'],
            'full_bio' => ['bs' => 'Puna javna biografija.'],
            // short_bio eksplicitno public, full_bio BEZ unosa — default je otvoren
            // (DENTIST-PROFILES.md: stomatolog "može ograničiti neobavezna polja").
            'field_visibility' => ['short_bio' => FieldVisibility::Public->value],
        ]);

        $providerData = $this->publicProviderEntry($location);

        $this->assertSame('Kratka javna biografija.', $providerData['short_bio'] ?? null, 'Eksplicitno public polje mora biti u javnom izlazu.');
        $this->assertSame('Puna javna biografija.', $providerData['full_bio'] ?? null, 'Polje bez field_visibility unosa je public po defaultu.');
    }

    public function test_license_number_and_document_are_never_serialized_structurally(): void
    {
        [$organization] = $this->makeOwnerAdmin();
        $location = $this->makePublicLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Licenca']);
        $this->engageProvider($organization, $location, $provider);

        $secretNumber = 'TAJNI-LICENCNI-BROJ-99887766';
        $secretDocumentKey = 'licenses/tajni-dokaz-'.Str::random(8).'.pdf';

        ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => $secretNumber,
            'license_number_hash' => 'hash-'.Str::random(12),
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => 'verified',
            'expires_on' => CarbonImmutable::now()->addYear(),
            'evidence_object_key' => $secretDocumentKey,
            'verification_note' => 'Interna napomena verifikatora.',
        ]);

        ProviderProfile::create([
            'provider_id' => $provider->id,
            'short_bio' => ['bs' => 'Javna biografija.'],
            // Namjeran "napad": i kad bi neko u jsonb ugurao licencna polja kao public,
            // whitelist u serializeru znači da za njih uopšte nema izvora u izlazu.
            'field_visibility' => [
                'license_number' => FieldVisibility::Public->value,
                'license_number_enc' => FieldVisibility::Public->value,
                'evidence_object_key' => FieldVisibility::Public->value,
            ],
        ]);

        $response = $this->publicResponse($location);

        // Strukturno: nijedan ključ u CIJELOM odgovoru (rekurzivno) ne smije ni pominjati licencu.
        $this->assertNoKeyContainsRecursively($response, 'license');
        $this->assertNoKeyContainsRecursively($response, 'evidence');

        // Sadržajno: ni vrijednosti ne smiju postojati nigdje u serijalizovanom odgovoru.
        $json = (string) json_encode($response);
        $this->assertStringNotContainsString($secretNumber, $json, 'Broj licence NE SMIJE postojati u javnom odgovoru.');
        $this->assertStringNotContainsString($secretDocumentKey, $json, 'Ključ dokaznog dokumenta NE SMIJE postojati u javnom odgovoru.');
        $this->assertStringNotContainsString('license_number', $json);
        $this->assertStringNotContainsString('Interna napomena verifikatora', $json);
    }

    public function test_unknown_visibility_level_fails_closed(): void
    {
        $this->assertSame(FieldVisibility::Internal, FieldVisibility::forField(['full_bio' => 'javno-molim'], 'full_bio'));
        $this->assertSame(FieldVisibility::Internal, FieldVisibility::forField(['full_bio' => 42], 'full_bio'));
        $this->assertSame(FieldVisibility::Public, FieldVisibility::forField([], 'full_bio'));

        [$organization] = $this->makeOwnerAdmin();
        $location = $this->makePublicLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Tipfeler']);
        $this->engageProvider($organization, $location, $provider);

        ProviderProfile::create([
            'provider_id' => $provider->id,
            'full_bio' => ['bs' => 'Biografija iza tipfelera.'],
            'field_visibility' => ['full_bio' => 'publik'],
        ]);

        $this->assertArrayNotHasKey(
            'full_bio',
            $this->publicProviderEntry($location),
            'Nepoznat nivo vidljivosti mora pasti na internal (fail closed), nikad tiho na public.',
        );
    }

    public function test_filament_preview_returns_same_content_as_public_serialization(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makePublicLocation($organization);
        $provider = Provider::create(['display_name' => 'Dr. Pregled']);
        $this->engageProvider($organization, $location, $provider);

        $profile = ProviderProfile::create([
            'provider_id' => $provider->id,
            'short_bio' => ['bs' => 'Javna biografija za preview.'],
            'full_bio' => ['bs' => 'Interni tekst koji preview ne smije prikazati.'],
            'field_visibility' => ['full_bio' => FieldVisibility::Internal->value],
        ]);

        // (a) Preview izvor podataka == provider unos u stvarnom javnom odgovoru (isti serializer).
        $this->assertSame(
            $this->publicProviderEntry($location),
            ProviderProfilePublicPreview::publicView($profile->refresh()),
            'Preview MORA vratiti identičan sadržaj kao javna serijalizacija (jedan izvor istine).',
        );

        // (b) Renderovana Filament stranica prikazuje javno polje, a interno NIGDJE ne postoji.
        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ViewProviderProfile::class, ['record' => $provider->id])
            ->assertSuccessful()
            ->assertSee('Javni pregled')
            ->assertSee('Javna biografija za preview.')
            ->assertDontSee('Interni tekst koji preview ne smije prikazati.');
    }

    /**
     * Rekurzivna strukturna provjera: nijedan ključ (na bilo kojoj dubini) ne sadrži $needle.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function assertNoKeyContainsRecursively(array $data, string $needle): void
    {
        foreach ($data as $key => $value) {
            $this->assertStringNotContainsStringIgnoringCase(
                $needle,
                (string) $key,
                sprintf('Javni odgovor sadrži zabranjen ključ "%s" (traženo: "%s").', (string) $key, $needle),
            );

            if (is_array($value)) {
                $this->assertNoKeyContainsRecursively($value, $needle);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function publicResponse(Location $location): array
    {
        $service = new PublicProfileService(
            new LocationOpeningHoursOpenNowResolver,
            new SponsoredPlacementService,
            new PricingDisplayService,
        );

        $publicSlug = $location->public_slug;
        $this->assertNotNull($publicSlug);

        return $service->findBySlug($publicSlug);
    }

    /**
     * Jedini provider unos iz punog javnog odgovora za lokaciju.
     *
     * @return array<string, mixed>
     */
    private function publicProviderEntry(Location $location): array
    {
        $providers = $this->publicResponse($location)['providers'];
        $this->assertIsArray($providers);
        $this->assertCount(1, $providers);
        $providerData = $providers[0];
        $this->assertIsArray($providerData);

        /** @var array<string, mixed> $providerData */
        return $providerData;
    }

    private function makePublicLocation(Organization $organization): Location
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Location => Location::create([
                'organization_id' => $organization->id,
                'name' => 'Ordinacija Vidljivost',
                'timezone' => 'Europe/Sarajevo',
                'public_listed' => true,
                'public_slug' => 'ordinacija-vidljivost-'.Str::random(8),
            ]),
        );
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

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeOwnerAdmin(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija Vidljivost d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija Vidljivost',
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

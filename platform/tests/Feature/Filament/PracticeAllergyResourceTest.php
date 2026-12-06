<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\Allergies\Pages\CreateAllergy;
use App\Filament\Practice\Resources\Allergies\Pages\ListAllergies;
use App\Filament\Practice\Resources\Allergies\Tables\AllergiesTable;
use App\Models\Allergy;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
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
 * tasks.md T203 — Filament "Practice" panel resurs za alergije (App\Models\Allergy).
 *
 * Dokazuje:
 *   (a) korisnik sa AKTIVNIM owner_admin članstvom u organizaciji A vidi sopstvenu alergiju kroz
 *       ListAllergies ali NE alergiju organizacije B — tenant izolacija kroz Filament
 *       resurs/tabelu (isti obrazac kao PracticeLocationClosureResourceTest);
 *   (b) kreiranje kroz CreateAllergy tačno upisuje `organization_id` (iz TenantContext) i
 *       `recorded_by` (autor — provider trenutnog korisnika, iz CurrentUserContext preko
 *       User::provider()) — spec.md US-03 acceptance "svaki klinički zapis ima autora i ordinaciju";
 *   (c) `criticality = 'high'` je vizuelno istaknuta u tabeli (Tables\AllergiesTable::criticalityColor())
 *       drugačijom bojom nego 'low', i badge tekst za visoku kritičnost je vidljiv u renderovanoj tabeli.
 */
final class PracticeAllergyResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_organizations_allergy_but_not_other_organizations_allergy(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdminWithProvider();
        [$organizationB] = $this->makeOwnerAdminWithProvider();

        $recordA = $this->createPatientRecordFor($organizationA);
        $recordB = $this->createPatientRecordFor($organizationB);

        $allergyA = $this->createAllergyFor($organizationA, $recordA);
        $allergyB = $this->createAllergyFor($organizationB, $recordB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListAllergies::class)
            ->assertCanSeeTableRecords([$allergyA])
            ->assertCanNotSeeTableRecords([$allergyB]);
    }

    public function test_creating_allergy_via_form_stamps_author_provider_and_organization(): void
    {
        [$organization, $user, $provider] = $this->makeOwnerAdminWithProvider();
        $record = $this->createPatientRecordFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateAllergy::class)
            ->fillForm([
                'organization_patient_record_id' => $record->id,
                'substance_text' => 'Amoksicilin',
                'criticality' => 'high',
                'verification_status' => 'confirmed',
                'reaction' => 'Osip',
                'recorded_at' => '2026-08-01 10:00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Allergy::query()
            ->where('organization_id', $organization->id)
            ->where('substance_text', 'Amoksicilin')
            ->firstOrFail();

        $this->assertSame($organization->id, $created->organization_id);
        $this->assertSame($record->patient_identity_id, $created->patient_identity_id);
        $this->assertSame($provider->id, $created->recorded_by);
        $this->assertSame('high', $created->criticality);
    }

    public function test_high_criticality_allergy_is_visually_distinguished_from_low_criticality(): void
    {
        [$organization, $user] = $this->makeOwnerAdminWithProvider();
        $record = $this->createPatientRecordFor($organization);

        $highAllergy = $this->createAllergyFor($organization, $record, criticality: 'high', substanceText: 'Penicilin');
        $lowAllergy = $this->createAllergyFor($organization, $record, criticality: 'low', substanceText: 'Polen');

        // Badge boja se racuna kroz Tables\AllergiesTable::criticalityColor() — direktno testabilno
        // pravilo (spec.md US-03 acceptance), nezavisno od Livewire renderovanja.
        $this->assertSame('danger', AllergiesTable::criticalityColor('high'));
        $this->assertSame('warning', AllergiesTable::criticalityColor('low'));
        $this->assertNotSame(
            AllergiesTable::criticalityColor($highAllergy->criticality),
            AllergiesTable::criticalityColor($lowAllergy->criticality),
        );

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $component = Livewire::test(ListAllergies::class)
            ->assertCanSeeTableRecords([$highAllergy, $lowAllergy]);

        $component->assertSee('Visoka (kritična)');
        $component->assertSee('Niska');
    }

    /**
     * @return array{0: Organization, 1: User, 2: Provider}
     */
    private function makeOwnerAdminWithProvider(): array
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

        $provider = Provider::create([
            'user_id' => $user->id,
            'display_name' => 'Dr. '.Str::random(6),
        ]);

        return [$organization, $user, $provider];
    }

    private function createPatientRecordFor(Organization $organization): OrganizationPatientRecord
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): OrganizationPatientRecord => (new PatientRegistrar)->register(
                ['legal_name' => 'Test Pacijent '.Str::random(4)],
                $organization->id,
            ),
        );
    }

    private function createAllergyFor(
        Organization $organization,
        OrganizationPatientRecord $record,
        string $criticality = 'high',
        string $substanceText = 'Penicilin',
    ): Allergy {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Allergy => Allergy::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $record->patient_identity_id,
                'substance_text' => $substanceText,
                'criticality' => $criticality,
                'verification_status' => 'confirmed',
                'recorded_at' => CarbonImmutable::now(),
            ]),
        );
    }
}

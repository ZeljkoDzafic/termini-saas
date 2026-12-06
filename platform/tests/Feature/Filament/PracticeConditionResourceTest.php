<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClinicalRecordStatus;
use App\Filament\Practice\Resources\Conditions\Pages\CreateCondition;
use App\Filament\Practice\Resources\Conditions\Pages\EditCondition;
use App\Filament\Practice\Resources\Conditions\Pages\ListConditions;
use App\Models\Condition;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PracticeRelationship;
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
 * tasks.md T203 — Filament "Practice" panel resurs za dijagnoze (App\Models\Condition).
 *
 * Dokazuje:
 *   (a) tenant izolacija kroz ListConditions (isti obrazac kao PracticeAllergyResourceTest);
 *   (b) kreiranje kroz CreateCondition tačno upisuje `organization_id`, `author_provider_id`
 *       (autor trenutnog korisnika preko User::provider()) i `record_status = 'draft'`
 *       (App\Domain\Clinical\Record\ConditionService::record());
 *   (c) Ustav §4: pokušaj izmjene VEĆ POTPISANE dijagnoze kroz EditCondition je vidljivo odbijen
 *       (notifikacija), zapis ostaje bajt-identičan.
 */
final class PracticeConditionResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_organizations_condition_but_not_other_organizations_condition(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdminWithProvider();
        [$organizationB] = $this->makeOwnerAdminWithProvider();

        $recordA = $this->createPatientRecordFor($organizationA);
        $recordB = $this->createPatientRecordFor($organizationB);

        $conditionA = $this->createConditionFor($organizationA, $recordA);
        $conditionB = $this->createConditionFor($organizationB, $recordB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListConditions::class)
            ->assertCanSeeTableRecords([$conditionA])
            ->assertCanNotSeeTableRecords([$conditionB]);
    }

    public function test_creating_condition_via_form_stamps_author_provider_organization_and_draft_status(): void
    {
        [$organization, $user, $provider] = $this->makeOwnerAdminWithProvider();
        $record = $this->createPatientRecordFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateCondition::class)
            ->fillForm([
                'organization_patient_record_id' => $record->id,
                'condition_text' => 'Karijes',
                'clinical_status' => 'active',
                'onset_date' => '2026-07-01',
                'effective_at' => '2026-08-01 10:00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Condition::query()
            ->where('organization_id', $organization->id)
            ->where('condition_text', 'Karijes')
            ->firstOrFail();

        $this->assertSame($organization->id, $created->organization_id);
        $this->assertSame($record->patient_identity_id, $created->patient_identity_id);
        $this->assertSame($provider->id, $created->author_provider_id);
        $this->assertSame(ClinicalRecordStatus::Draft, $created->record_status);
    }

    public function test_editing_signed_condition_is_rejected_and_leaves_record_unchanged(): void
    {
        [$organization, $user] = $this->makeOwnerAdminWithProvider();
        $record = $this->createPatientRecordFor($organization);
        $condition = $this->createConditionFor($organization, $record, ClinicalRecordStatus::Signed);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(EditCondition::class, ['record' => $condition->getRouteKey()])
            ->fillForm(['condition_text' => 'Izmijenjena dijagnoza'])
            ->call('save')
            ->assertNotified('Izmjena odbijena — zapis je potpisan');

        $fresh = $condition->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('Karijes', $fresh->condition_text);
        $this->assertSame(ClinicalRecordStatus::Signed, $fresh->record_status);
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

    /**
     * App\Support\Authorization\AccessEvaluator::evaluateCareRelationship() zahtijeva AKTIVAN
     * PracticeRelationship (organizacija <-> pacijent) za bilo koju pacijent-scoped dozvolu
     * (Permission::ClinicalSign je patient-scoped) — ConditionPolicy::update() bez ovoga vraća
     * 403 (care_relationship faktor pada), bez obzira na ulogu korisnika. create() ne prolazi
     * kroz ovaj faktor (poziva se bez $patient), zato ga CreateCondition test nije trebao.
     */
    private function createPatientRecordFor(Organization $organization): OrganizationPatientRecord
    {
        return app(TenantContext::class)->runFor($organization->id, function () use ($organization): OrganizationPatientRecord {
            $record = (new PatientRegistrar)->register(
                ['legal_name' => 'Test Pacijent '.Str::random(4)],
                $organization->id,
            );

            PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $record->patient_identity_id,
                'status' => 'active',
            ]);

            return $record;
        });
    }

    private function createConditionFor(
        Organization $organization,
        OrganizationPatientRecord $record,
        ClinicalRecordStatus $recordStatus = ClinicalRecordStatus::Draft,
    ): Condition {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Condition => Condition::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $record->patient_identity_id,
                'condition_text' => 'Karijes',
                'clinical_status' => 'active',
                'record_status' => $recordStatus,
                'effective_at' => CarbonImmutable::now(),
            ]),
        );
    }
}

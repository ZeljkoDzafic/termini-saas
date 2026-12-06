<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ProcedureStatus;
use App\Enums\TreatmentPlanStatus;
use App\Filament\Practice\Resources\Procedures\Pages\CreateProcedure;
use App\Filament\Practice\Resources\Procedures\Pages\ListProcedures;
use App\Filament\Practice\Resources\Procedures\Tables\ProceduresTable;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Procedure;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T206 — Filament "Practice" panel resurs za proceduru
 * (App\Filament\Practice\Resources\Procedures\ProcedureResource), na vrh već testirane
 * App\Domain\Clinical\TreatmentPlan\ProcedureService (vidi
 * tests/Feature/Clinical/TreatmentPlanAndProcedureTest.php::
 * test_procedure_can_reference_tooth_event_treatment_plan_or_neither za isti obrazac provjeren
 * direktno kroz servis).
 *
 * Dokazuje:
 *   (a) tenant izolacija kroz ListProcedures (isti obrazac kao
 *       PracticeTreatmentPlanResourceTest);
 *   (b) sva tri oblika reference iz spec.md US-04 kroz CreateProcedure formu: zub (tooth_event_id
 *       preko ToothScope), plan terapije (treatment_plan_id), i nijedno;
 *   (c) nevažeći prelaz je odbijen sa notifikacijom i NE mijenja status (isti obrazac kao
 *       PracticeTreatmentPlanResourceTest — dugme za njega nije ni vidljivo, pa se direktno
 *       poziva ISTA metoda koju bi dugme pozvalo), dok VAŽEĆI prelaz kroz stvarni klik uspijeva.
 */
final class PracticeProcedureResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_procedure_but_not_other_organizations_procedure(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $patientA = $this->makePatientWithRelationship($organizationA);
        $providerA = $this->makeEngagedProvider($organizationA, 'Dr. A');
        $procedureA = $this->createProcedure($organizationA, $patientA, $providerA, 'Procedura A');

        $patientB = $this->makePatientWithRelationship($organizationB);
        $providerB = $this->makeEngagedProvider($organizationB, 'Dr. B');
        $procedureB = $this->createProcedure($organizationB, $patientB, $providerB, 'Procedura B');

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListProcedures::class)
            ->assertCanSeeTableRecords([$procedureA])
            ->assertCanNotSeeTableRecords([$procedureB]);
    }

    public function test_creating_procedure_referencing_a_tooth_event_through_the_form(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProcedure::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'procedure_text' => 'Plombiranje 11',
                'reference_mode' => 'tooth',
                'scope_type' => 'tooth',
                'tooth_code' => '11',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $procedure = Procedure::query()
            ->where('organization_id', $organization->id)
            ->where('procedure_text', 'Plombiranje 11')
            ->firstOrFail();

        $this->assertNotNull($procedure->tooth_event_id);
        $this->assertNull($procedure->treatment_plan_id);
        $this->assertSame('11', $procedure->toothEvent?->tooth_code);
    }

    public function test_creating_procedure_referencing_a_treatment_plan_through_the_form(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');
        $plan = $this->createTreatmentPlan($organization, $patient, $provider, 'Plan terapije');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProcedure::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'procedure_text' => 'Konsultacija u sklopu plana terapije',
                'reference_mode' => 'plan',
                'treatment_plan_id' => $plan->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $procedure = Procedure::query()
            ->where('organization_id', $organization->id)
            ->where('procedure_text', 'Konsultacija u sklopu plana terapije')
            ->firstOrFail();

        $this->assertNull($procedure->tooth_event_id);
        $this->assertSame($plan->id, $procedure->treatment_plan_id);
    }

    public function test_creating_procedure_with_no_reference_through_the_form(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateProcedure::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'procedure_text' => 'Opšta konsultacija',
                'reference_mode' => 'none',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $procedure = Procedure::query()
            ->where('organization_id', $organization->id)
            ->where('procedure_text', 'Opšta konsultacija')
            ->firstOrFail();

        $this->assertNull($procedure->tooth_event_id);
        $this->assertNull($procedure->treatment_plan_id);
    }

    public function test_invalid_transition_is_rejected_with_notification_and_leaves_status_unchanged(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');
        $procedure = $this->createProcedure($organization, $patient, $provider, 'Procedura');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        // 'planned' -> 'completed' nije u ProcedureService::ALLOWED_TRANSITIONS (samo
        // in_progress/cancelled iz 'planned'), pa dugme "Završi" namjerno nije vidljivo za ovaj
        // zapis — vidi komentar u PracticeTreatmentPlanResourceTest za zašto se ovdje direktno
        // poziva ISTA metoda koju bi to dugme pozvalo umjesto klika na skriveno dugme.
        Livewire::test(ListProcedures::class)
            ->assertTableActionHidden('complete', $procedure);

        ProceduresTable::transition($procedure, ProcedureStatus::Completed);

        Notification::assertNotified('Prelaz nije dozvoljen');
        $stillPlanned = $procedure->fresh();
        $this->assertNotNull($stillPlanned);
        $this->assertSame(ProcedureStatus::Planned, $stillPlanned->status);

        // 'planned' -> 'in_progress' JESTE dozvoljen.
        Livewire::test(ListProcedures::class)
            ->assertTableActionVisible('start', $procedure)
            ->callTableAction('start', $procedure)
            ->assertNotified('Status procedure ažuriran');

        $inProgress = $procedure->fresh();
        $this->assertNotNull($inProgress);
        $this->assertSame(ProcedureStatus::InProgress, $inProgress->status);
    }

    private function createProcedure(Organization $organization, PatientIdentity $patient, Provider $provider, string $text): Procedure
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Procedure => Procedure::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'procedure_text' => $text,
                'status' => ProcedureStatus::Planned,
                'record_status' => ClinicalRecordStatus::Draft,
            ]),
        );
    }

    private function createTreatmentPlan(Organization $organization, PatientIdentity $patient, Provider $provider, string $title): TreatmentPlan
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): TreatmentPlan => TreatmentPlan::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'title' => $title,
                'description' => [],
                'status' => TreatmentPlanStatus::Proposed,
                'record_status' => ClinicalRecordStatus::Draft,
            ]),
        );
    }

    private function makePatientWithRelationship(Organization $organization): PatientIdentity
    {
        $patient = PatientIdentity::create([]);

        app(TenantContext::class)->runFor(
            $organization->id,
            fn () => PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'status' => 'active',
            ]),
        );

        return $patient;
    }

    private function makeEngagedProvider(Organization $organization, string $displayName): Provider
    {
        $provider = Provider::create([
            'display_name' => $displayName,
        ]);

        app(TenantContext::class)->runFor(
            $organization->id,
            fn () => ProviderEngagement::create([
                'provider_id' => $provider->id,
                'organization_id' => $organization->id,
                'relationship_type' => 'employed',
                'role' => 'dentist',
                'starts_on' => CarbonImmutable::now()->subMonth()->toDateString(),
                'ends_on' => null,
            ]),
        );

        return $provider;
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

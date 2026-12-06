<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Filament\Practice\Resources\TreatmentPlans\Pages\CreateTreatmentPlan;
use App\Filament\Practice\Resources\TreatmentPlans\Pages\ListTreatmentPlans;
use App\Filament\Practice\Resources\TreatmentPlans\Tables\TreatmentPlansTable;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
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
 * tasks.md T206 — Filament "Practice" panel resurs za plan terapije
 * (App\Filament\Practice\Resources\TreatmentPlans\TreatmentPlanResource), na vrh već testirane
 * App\Domain\Clinical\TreatmentPlan\TreatmentPlanService (vidi
 * tests/Feature/Clinical/TreatmentPlanAndProcedureTest.php za isti prelazni graf provjeren
 * direktno kroz servis).
 *
 * Dokazuje:
 *   (a) korisnik sa AKTIVNIM owner_admin članstvom u organizaciji A vidi sopstveni plan terapije
 *       kroz ListTreatmentPlans ali NE plan organizacije B — tenant izolacija kroz Filament
 *       resurs/tabelu;
 *   (b) kreiranje kroz CreateTreatmentPlan ide preko TreatmentPlanService::propose() i novi plan
 *       slijeće u početni status ('proposed'/'draft'), nikad kroz direktan Eloquent create;
 *   (c) nevažeći prelaz (TreatmentPlansTable::transition(), isti kod koji zove i dugme "Završi")
 *       je odbijen sa vidljivom notifikacijom i NE mijenja status u bazi — dugme za taj prelaz
 *       namjerno NIJE ni vidljivo za trenutni status (Filament testni sloj odbija klik na skriveno
 *       dugme kao grešku testa, pa se ovdje direktno poziva ISTA metoda koju bi dugme pozvalo,
 *       vidi TreatmentPlansTable::transition() komentar), dok VAŽEĆI prelaz kroz stvarni klik na
 *       tabelarnu akciju uspijeva i mijenja status;
 *   (d) "Revidiraj" akcija (TreatmentPlanService::revise()) pravi novu verziju kad je plan već
 *       'signed' (isti obrazac kao TreatmentPlanAndProcedureTest::
 *       test_treatment_plan_revise_creates_new_version_and_marks_original_corrected).
 */
final class PracticeTreatmentPlanResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_treatment_plan_but_not_other_organizations_plan(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $patientA = $this->makePatientWithRelationship($organizationA);
        $providerA = $this->makeEngagedProvider($organizationA, 'Dr. A');
        $planA = $this->createPlan($organizationA, $patientA, $providerA, 'Plan A');

        $patientB = $this->makePatientWithRelationship($organizationB);
        $providerB = $this->makeEngagedProvider($organizationB, 'Dr. B');
        $planB = $this->createPlan($organizationB, $patientB, $providerB, 'Plan B');

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListTreatmentPlans::class)
            ->assertCanSeeTableRecords([$planA])
            ->assertCanNotSeeTableRecords([$planB]);
    }

    public function test_creating_treatment_plan_through_form_calls_propose_and_lands_in_proposed_status(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateTreatmentPlan::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'title' => 'Sanacija karijesa',
                'description_note' => 'Napomena o planu',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $plan = TreatmentPlan::query()
            ->where('organization_id', $organization->id)
            ->where('title', 'Sanacija karijesa')
            ->firstOrFail();

        $this->assertSame(TreatmentPlanStatus::Proposed, $plan->status);
        $this->assertSame(ClinicalRecordStatus::Draft, $plan->record_status);
        $this->assertSame($patient->id, $plan->patient_identity_id);
        $this->assertSame('Napomena o planu', $plan->description['note'] ?? null);
    }

    public function test_invalid_transition_is_rejected_with_notification_and_leaves_status_unchanged(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');
        $plan = $this->createPlan($organization, $patient, $provider, 'Plan terapije');

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        // 'proposed' -> 'completed' preskače korake i nije u ALLOWED_TRANSITIONS, pa
        // TreatmentPlansTable::isTransitionAllowed() namjerno ne prikazuje dugme "Završi" za ovaj
        // zapis (provjereno ispod) — Filament-ov testni sloj odbija klik na skriveno dugme kao
        // grešku testa (assertActionVisible), pa se ovdje direktno poziva ISTA metoda koju bi to
        // dugme pozvalo (TreatmentPlansTable::transition()), da se dokaže da odbijanje ide preko
        // vidljive notifikacije, ne tihog no-opa niti 500-ke.
        Livewire::test(ListTreatmentPlans::class)
            ->assertTableActionHidden('complete', $plan);

        TreatmentPlansTable::transition($plan, TreatmentPlanStatus::Completed);

        Notification::assertNotified('Prelaz nije dozvoljen');
        $stillProposed = $plan->fresh();
        $this->assertNotNull($stillProposed);
        $this->assertSame(TreatmentPlanStatus::Proposed, $stillProposed->status);

        // 'proposed' -> 'accepted' JESTE dozvoljen — dugme je vidljivo i stvarni klik uspijeva.
        Livewire::test(ListTreatmentPlans::class)
            ->assertTableActionVisible('accept', $plan)
            ->callTableAction('accept', $plan)
            ->assertNotified('Status plana terapije ažuriran');

        $accepted = $plan->fresh();
        $this->assertNotNull($accepted);
        $this->assertSame(TreatmentPlanStatus::Accepted, $accepted->status);
    }

    public function test_revise_action_creates_new_version_of_a_signed_plan(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $patient = $this->makePatientWithRelationship($organization);
        $provider = $this->makeEngagedProvider($organization, 'Dr. Test');
        $plan = $this->createPlan($organization, $patient, $provider, 'Prvobitni plan');
        $plan->record_status = ClinicalRecordStatus::Signed;
        $plan->save();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ListTreatmentPlans::class)
            ->callTableAction('revise', $plan, data: [
                'title' => 'Revidirani plan',
                'description_note' => 'Nova napomena',
            ])
            ->assertNotified('Plan terapije revidiran — nova verzija je kreirana');

        $original = TreatmentPlan::withoutTenantScope()->findOrFail($plan->id);
        $this->assertSame(ClinicalRecordStatus::Corrected, $original->record_status);
        $this->assertSame('Prvobitni plan', $original->title);

        $revised = TreatmentPlan::query()->where('supersedes_id', $plan->id)->firstOrFail();
        $this->assertSame('Revidirani plan', $revised->title);
        $this->assertSame(ClinicalRecordStatus::Signed, $revised->record_status);
    }

    private function createPlan(Organization $organization, PatientIdentity $patient, Provider $provider, string $title): TreatmentPlan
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

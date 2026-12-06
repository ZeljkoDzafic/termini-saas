<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\Record\Exceptions\InvalidCorrectionStateException;
use App\Domain\Clinical\TreatmentPlan\ProcedureService;
use App\Domain\Clinical\TreatmentPlan\TreatmentPlanService;
use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\TreatmentPlan;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;

/**
 * T206 — dokazuje da postojeci (netestirani) TreatmentPlan/Procedure domenski kod stvarno radi:
 * procedura moze referencirati zub, plan terapije, ili nijedno (ProcedureService), plan terapije
 * prati proposed->accepted->in_progress->completed/cancelled prelaze
 * (TreatmentPlanService::ALLOWED_TRANSITIONS), a verzionisanje ide preko supersedes_id kroz
 * VersionedRecordService, isto kao u ostatku Clinical domena (Ustav §4).
 */
final class TreatmentPlanAndProcedureTest extends TestCase
{
    use DatabaseTransactions;

    private TreatmentPlanService $treatmentPlans;

    private ProcedureService $procedures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->treatmentPlans = new TreatmentPlanService;
        $this->procedures = new ProcedureService;
    }

    public function test_procedure_can_reference_tooth_event_treatment_plan_or_neither(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $plan = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Sanacija karijesa',
        );

        // Oblik 1: procedura vezana za konkretan zub (tooth_event_id), bez plana terapije.
        $withToothEvent = $this->procedures->createForScope(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('11')),
            procedureText: 'Plombiranje 11',
        );
        $this->assertNotNull($withToothEvent['procedure']->tooth_event_id);
        $this->assertNull($withToothEvent['procedure']->treatment_plan_id);

        // Oblik 2: procedura vezana za plan terapije, bez konkretnog zuba (npr. konsultacija u
        // sklopu plana koji jos nije razlozen po zubima).
        $withTreatmentPlan = $this->procedures->create(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            procedureText: 'Konsultacija u sklopu plana terapije',
            treatmentPlanId: $plan->id,
        );
        $this->assertNull($withTreatmentPlan->tooth_event_id);
        $this->assertSame($plan->id, $withTreatmentPlan->treatment_plan_id);

        // Oblik 3: procedura bez ijedne reference — opseg je opisan samo tekstom (npr. regija/
        // vilica koja nije razlozena kroz ToothEventRecorder u ovom pozivu).
        $withoutReference = $this->procedures->create(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            procedureText: 'Opsta konsultacija',
        );
        $this->assertNull($withoutReference->tooth_event_id);
        $this->assertNull($withoutReference->treatment_plan_id);
    }

    public function test_treatment_plan_follows_proposed_accepted_in_progress_completed_lifecycle(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $plan = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Plan terapije',
        );
        $this->assertSame(TreatmentPlanStatus::Proposed, $plan->status);

        $plan = $this->treatmentPlans->transition($plan, TreatmentPlanStatus::Accepted);
        $this->assertSame(TreatmentPlanStatus::Accepted, $plan->status);

        $plan = $this->treatmentPlans->transition($plan, TreatmentPlanStatus::InProgress);
        $this->assertSame(TreatmentPlanStatus::InProgress, $plan->status);

        $plan = $this->treatmentPlans->transition($plan, TreatmentPlanStatus::Completed);
        $this->assertSame(TreatmentPlanStatus::Completed, $plan->status);

        // Completed je terminalno stanje — TreatmentPlanService::ALLOWED_TRANSITIONS ga mapira
        // na praznu listu, pa svaki dalji prelaz mora pucati, ne tiho uspjeti.
        $this->expectException(LogicException::class);
        $this->treatmentPlans->transition($plan, TreatmentPlanStatus::InProgress);
    }

    public function test_treatment_plan_transition_rejects_skipping_states(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $plan = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Plan terapije',
        );

        // proposed -> completed direktno nije u ALLOWED_TRANSITIONS listi.
        $this->expectException(LogicException::class);
        $this->treatmentPlans->transition($plan, TreatmentPlanStatus::Completed);
    }

    public function test_treatment_plan_can_be_cancelled_from_proposed_or_accepted(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $planCancelledFromProposed = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Plan A',
        );
        $planCancelledFromProposed = $this->treatmentPlans->transition($planCancelledFromProposed, TreatmentPlanStatus::Cancelled);
        $this->assertSame(TreatmentPlanStatus::Cancelled, $planCancelledFromProposed->status);

        $planCancelledFromAccepted = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Plan B',
        );
        $planCancelledFromAccepted = $this->treatmentPlans->transition($planCancelledFromAccepted, TreatmentPlanStatus::Accepted);
        $planCancelledFromAccepted = $this->treatmentPlans->transition($planCancelledFromAccepted, TreatmentPlanStatus::Cancelled);
        $this->assertSame(TreatmentPlanStatus::Cancelled, $planCancelledFromAccepted->status);

        // Cancelled je takodje terminalno stanje.
        $this->expectException(LogicException::class);
        $this->treatmentPlans->transition($planCancelledFromAccepted, TreatmentPlanStatus::Accepted);
    }

    /**
     * Ustav §4 obrazac (isti kao VersionedRecordService koristi VersionedRecordService
     * korekcija drugdje u Clinical domenu): revise() pravi NOVI red sa supersedes_id ka
     * originalu i original oznacava kao 'corrected', bez mijenjanja sadrzaja originala.
     */
    public function test_treatment_plan_revise_creates_new_version_and_marks_original_corrected(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $plan = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Prvobitni plan terapije',
        );

        // correct() (pozvano iz revise()) zahtijeva 'signed' original — u ovom domenu ne
        // postoji poseban "sign()" korak u servisu, pa test direktno postavlja record_status
        // kako bi simulirao vec potpisan zapis prije korekcije.
        $plan->record_status = ClinicalRecordStatus::Signed;
        $plan->save();

        // VersionedRecordService::correct() oznacava original preko $model->newQuery(), koji
        // (za razliku od newModelQuery() koriscenog pri kreiranju) PRIMJENJUJE BelongsToTenant
        // scope — bez aktivnog TenantContext-a ovaj poziv baca MissingTenantContextException,
        // sto je ocekivano ponasanje (AGENTS.md pravilo #2), ne bug ovog testa.
        app(TenantContext::class)->set($organization->id);

        $revised = $this->treatmentPlans->revise($plan, ['title' => 'Revidirani plan terapije']);

        $this->assertSame($plan->id, $revised->supersedes_id);
        $this->assertSame('Revidirani plan terapije', $revised->title);
        $this->assertSame(ClinicalRecordStatus::Signed, $revised->record_status);
        $this->assertNotSame($plan->id, $revised->id);

        $original = TreatmentPlan::withoutTenantScope()->findOrFail($plan->id);
        $this->assertSame(ClinicalRecordStatus::Corrected, $original->record_status);
        $this->assertSame('Prvobitni plan terapije', $original->title);
    }

    public function test_treatment_plan_revise_rejects_a_draft_plan(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $plan = $this->treatmentPlans->propose(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            title: 'Plan terapije',
        );
        $this->assertSame(ClinicalRecordStatus::Draft, $plan->record_status);

        // Draft se mijenja direktnim update()-om, ne korekcijom — revise() nad draft planom
        // mora pucati na isti nacin kao VersionedRecordService::correct() drugdje u domenu.
        $this->expectException(InvalidCorrectionStateException::class);
        $this->treatmentPlans->revise($plan, ['title' => 'Pokusaj korekcije drafta']);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makeProvider(): Provider
    {
        return Provider::create([
            'display_name' => 'Dr. Test',
        ]);
    }
}

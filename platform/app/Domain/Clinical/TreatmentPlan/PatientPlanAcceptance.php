<?php

declare(strict_types=1);

namespace App\Domain\Clinical\TreatmentPlan;

use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Procedure;
use App\Models\TreatmentPlan;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pacijent u portalu vidi predlozene planove terapije (postupci i predracun) i prihvata ih
 * (analiza konkurencije: "plan sa predracunom, pacijent prihvata u aplikaciji"). Citanje i
 * izmjena idu po ordinaciji, uz RLS varijablu i kontekst; vlasnistvo je uvijek filter po
 * pacijentu prijavljenog korisnika.
 *
 * @phpstan-type PlanView array{id: string, title: string, practice: string, currency: string, estimate: ?string, created: string, procedures: list<string>}
 */
final class PatientPlanAcceptance
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly TreatmentPlanService $plans,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<PlanView>
     */
    public function proposed(PatientIdentity $patient): array
    {
        $result = [];

        foreach ($this->organizations($patient) as $organization) {
            $this->within($organization->id, function () use ($patient, $organization, &$result): void {
                $plans = TreatmentPlan::query()
                    ->where('patient_identity_id', $patient->id)
                    ->where('status', TreatmentPlanStatus::Proposed->value)
                    // Ispravljene (zamijenjene) verzije i greske se nikad ne nude pacijentu.
                    ->whereNotIn('record_status', [ClinicalRecordStatus::EnteredInError->value, ClinicalRecordStatus::Corrected->value])
                    ->orderByDesc('created_at')
                    ->get();

                foreach ($plans as $plan) {
                    $result[] = [
                        'id' => $plan->id,
                        'title' => $plan->title,
                        'practice' => $organization->public_name,
                        'currency' => $organization->default_currency,
                        'estimate' => PlanEstimate::of($plan),
                        'created' => $plan->created_at->format('d.m.Y.'),
                        'procedures' => array_values(Procedure::query()->where('treatment_plan_id', $plan->id)->pluck('procedure_text')->filter(fn (mixed $t): bool => is_string($t))->all()),
                    ];
                }
            });
        }

        return $result;
    }

    public function accept(PatientIdentity $patient, string $planId): void
    {
        foreach ($this->organizations($patient) as $organization) {
            $done = $this->within($organization->id, function () use ($patient, $planId): bool {
                $plan = TreatmentPlan::query()->whereKey($planId)->where('patient_identity_id', $patient->id)->lockForUpdate()->first();

                if (! $plan instanceof TreatmentPlan) {
                    return false;
                }

                // Provjera i statusa toka i valjanosti verzije pod lockom: stranica otvorena prije
                // revizije ne smije prihvatiti staru verziju (nalaz Codex review-a #9).
                if ($plan->status !== TreatmentPlanStatus::Proposed
                    || in_array($plan->record_status, [ClinicalRecordStatus::Corrected, ClinicalRecordStatus::EnteredInError], true)) {
                    throw new RuntimeException('Plan vise nije predlozen.');
                }

                $this->plans->transition($plan, TreatmentPlanStatus::Accepted);
                $plan->forceFill(['patient_accepted_at' => now()])->save();

                $this->audit->record(new AuditEvent(
                    action: 'treatment_plan.accepted_by_patient',
                    resourceType: 'treatment_plans',
                    resourceId: $plan->id,
                    patientIdentityId: $patient->id,
                    purpose: 'patient_self_service',
                    consentGrantId: null,
                    result: 'success',
                    context: ['estimate' => PlanEstimate::of($plan)],
                    actorUserId: $patient->user_id,
                    actingOrganizationId: $plan->organization_id,
                ));

                return true;
            });

            if ($done) {
                $this->audit->flush();

                return;
            }
        }

        throw new RuntimeException('Plan ne postoji ili ne pripada pacijentu.');
    }

    /**
     * @return list<Organization>
     */
    private function organizations(PatientIdentity $patient): array
    {
        $ids = PracticeRelationship::withoutTenantScope()->where('patient_identity_id', $patient->id)->where('status', 'active')->pluck('organization_id')->all();

        return array_values(Organization::query()->whereIn('id', $ids)->get()->all());
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function within(string $organizationId, callable $callback): mixed
    {
        return DB::transaction(function () use ($organizationId, $callback): mixed {
            $this->variable->set($organizationId);

            return $this->tenant->runFor($organizationId, $callback(...));
        });
    }
}

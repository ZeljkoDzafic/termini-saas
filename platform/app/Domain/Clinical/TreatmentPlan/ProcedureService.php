<?php

declare(strict_types=1);

namespace App\Domain\Clinical\TreatmentPlan;

use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothEventType;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ProcedureStatus;
use App\Models\Procedure;
use App\Models\ToothEvent;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * T206 — procedures.tooth_event_id je nullable (schema.sql sekcija 05): procedura moze
 * referencirati zub, plan terapije, ili nijedno. Opseg zub/povrsina/regija/vilica (spec.md
 * US-04) se razlaze preko ToothEventRecorder — vidi createForScope().
 */
final class ProcedureService
{
    private const array ALLOWED_TRANSITIONS = [
        'planned' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly ToothEventRecorder $recorder = new ToothEventRecorder,
    ) {}

    /**
     * Procedura vezana za odontogram: opseg (ToothScope) odredjuje jedan ili vise stvarnih FDI
     * zuba (regija/vilica pokrivaju vise zuba — vidi ToothScope::resolveTeeth()). Svaki
     * pogodjen zub dobija svoj tooth_events red; procedures red referencira PRVI (predstavnicki)
     * tooth_event_id, a puna lista se vraca pozivaocu radi potpunog audit traga.
     *
     * @return array{procedure: Procedure, tooth_events: list<ToothEvent>}
     */
    public function createForScope(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        ToothScope $scope,
        string $procedureText,
        ProcedureStatus $status = ProcedureStatus::Planned,
        ?string $encounterId = null,
        ?string $treatmentPlanId = null,
        ?string $procedureCode = null,
        ?CarbonImmutable $performedAt = null,
        ?CarbonImmutable $effectiveAt = null,
    ): array {
        $toothEvents = $this->recorder->record(
            organizationId: $organizationId,
            patientIdentityId: $patientIdentityId,
            authorProviderId: $authorProviderId,
            scope: $scope,
            eventType: ToothEventType::Procedure,
            status: $status === ProcedureStatus::Completed ? ToothEventStatus::Completed : ToothEventStatus::Planned,
            encounterId: $encounterId,
            clinicalCode: $procedureCode,
            effectiveAt: $effectiveAt,
        );

        $procedure = $this->create(
            organizationId: $organizationId,
            patientIdentityId: $patientIdentityId,
            authorProviderId: $authorProviderId,
            procedureText: $procedureText,
            status: $status,
            encounterId: $encounterId,
            treatmentPlanId: $treatmentPlanId,
            toothEventId: $toothEvents[0]->id,
            procedureCode: $procedureCode,
            performedAt: $performedAt,
        );

        return ['procedure' => $procedure, 'tooth_events' => $toothEvents];
    }

    public function create(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $procedureText,
        ProcedureStatus $status = ProcedureStatus::Planned,
        ?string $encounterId = null,
        ?string $treatmentPlanId = null,
        ?string $toothEventId = null,
        ?string $procedureCode = null,
        ?CarbonImmutable $performedAt = null,
    ): Procedure {
        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, CarbonImmutable::now());

        return Procedure::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'tooth_event_id' => $toothEventId,
            'treatment_plan_id' => $treatmentPlanId,
            'author_provider_id' => $authorProviderId,
            'procedure_code' => $procedureCode,
            'procedure_text' => $procedureText,
            'status' => $status,
            'performed_at' => $performedAt,
            'record_status' => ClinicalRecordStatus::Draft,
        ]);
    }

    public function transition(Procedure $procedure, ProcedureStatus $newStatus): Procedure
    {
        // ALLOWED_TRANSITIONS ima kljuc za svaku ProcedureStatus vrijednost, pa offset uvijek
        // postoji (PHPStan potvrdjuje) — `?? []` je uklonjen kao mrtav kod, bez promjene ponasanja.
        $allowed = self::ALLOWED_TRANSITIONS[$procedure->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw new LogicException(sprintf(
                "Prelaz procedure iz '%s' u '%s' nije dozvoljen.",
                $procedure->status->value,
                $newStatus->value,
            ));
        }

        $procedure->status = $newStatus;
        $procedure->save();

        return $procedure;
    }
}

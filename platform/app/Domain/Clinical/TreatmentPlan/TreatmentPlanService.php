<?php

declare(strict_types=1);

namespace App\Domain\Clinical\TreatmentPlan;

use App\Domain\Clinical\Record\VersionedRecordService;
use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\TreatmentPlan;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * T206 — plan terapije ima verzije (record_status + supersedes_id) i status
 * (proposed/accepted/in_progress/completed/cancelled).
 *
 * EDGE CASE iz spec.md: "plan terapije kroz vise ordinacija." Rjesenje: SVAKA ordinacija ima
 * SVOJ treatment_plans red za istog pacijenta — organization_id je tenant-owned kolona
 * (schema.sql sekcija 05), a data-model.md "Vlasnistvo" kaze eksplicitno "klinicki zapis:
 * ordinacija koja ga je kreirala." Plan ordinacije A se NE dijeli automatski sa ordinacijom B
 * preko zajednickog patient_identity_id. Ako pacijent zeli da ordinacija B VIDI plan ordinacije
 * A, to ide kroz consent_grant (data-model.md, ADR-0002) koji daje READ-ONLY projekciju
 * izvornog plana ordinaciji B — B ne moze mijenjati tudji plan. Ako ordinacija B zeli sopstvenu
 * strategiju lijecenja, jednostavno kreira SVOJ treatment_plans red (propose()) — ne postoji
 * mehanizam "zajednicki edit" izmedju dvije ordinacije u ovom modelu, sto je namjerno u skladu
 * sa Ustav §2 (ordinacija vlasnik kliconickog zapisa, pacijent kontrolise dijeljenje).
 */
final class TreatmentPlanService
{
    private const array ALLOWED_TRANSITIONS = [
        'proposed' => ['accepted', 'cancelled'],
        'accepted' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    /**
     * @param  array<string, mixed>  $description
     */
    public function propose(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $title,
        array $description = [],
        ?string $encounterId = null,
    ): TreatmentPlan {
        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, CarbonImmutable::now());

        return TreatmentPlan::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'author_provider_id' => $authorProviderId,
            'title' => $title,
            'description' => $description,
            'status' => TreatmentPlanStatus::Proposed,
            'record_status' => ClinicalRecordStatus::Draft,
        ]);
    }

    public function transition(TreatmentPlan $plan, TreatmentPlanStatus $newStatus): TreatmentPlan
    {
        // ALLOWED_TRANSITIONS ima kljuc za svaku TreatmentPlanStatus vrijednost, pa offset uvijek
        // postoji (PHPStan potvrdjuje) — `?? []` je uklonjen kao mrtav kod, bez promjene ponasanja.
        $allowed = self::ALLOWED_TRANSITIONS[$plan->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw new LogicException(sprintf(
                "Prelaz plana terapije iz '%s' u '%s' nije dozvoljen.",
                $plan->status->value,
                $newStatus->value,
            ));
        }

        $plan->status = $newStatus;
        $plan->save();

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $newAttributes
     */
    public function revise(TreatmentPlan $signedPlan, array $newAttributes): TreatmentPlan
    {
        /** @var TreatmentPlan $newVersion */
        $newVersion = $this->versioned->correct($signedPlan, $newAttributes, 'record_status');

        return $newVersion;
    }
}

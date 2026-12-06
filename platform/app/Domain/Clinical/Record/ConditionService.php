<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ConditionClinicalStatus;
use App\Models\Condition;
use Carbon\CarbonImmutable;

/**
 * T203/T1201 — conditions ima record_status + supersedes_id (schema.sql sekcija 05).
 */
final class ConditionService
{
    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $conditionText,
        ?string $encounterId = null,
        ?string $conditionCode = null,
        ConditionClinicalStatus $clinicalStatus = ConditionClinicalStatus::Active,
        ?CarbonImmutable $onsetDate = null,
        ?CarbonImmutable $effectiveAt = null,
    ): Condition {
        $effectiveAt ??= CarbonImmutable::now();

        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, $effectiveAt);

        return Condition::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'author_provider_id' => $authorProviderId,
            'condition_code' => $conditionCode,
            'condition_text' => $conditionText,
            'clinical_status' => $clinicalStatus,
            'onset_date' => $onsetDate,
            'record_status' => ClinicalRecordStatus::Draft,
            'effective_at' => $effectiveAt,
        ]);
    }

    public function sign(Condition $condition): Condition
    {
        $this->versioned->assertMutable($condition, 'record_status');
        $condition->record_status = ClinicalRecordStatus::Signed;
        $condition->save();

        return $condition;
    }

    /**
     * @param  array<string, mixed>  $newAttributes
     */
    public function correct(Condition $signed, array $newAttributes): Condition
    {
        /** @var Condition $newVersion */
        $newVersion = $this->versioned->correct($signed, $newAttributes, 'record_status');

        return $newVersion;
    }
}

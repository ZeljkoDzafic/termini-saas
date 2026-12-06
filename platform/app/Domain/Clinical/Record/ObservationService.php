<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Models\Observation;
use Carbon\CarbonImmutable;

/**
 * T203/T1201 — observations ima record_status + supersedes_id (schema.sql sekcija 05).
 */
final class ObservationService
{
    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        ?string $encounterId = null,
        ?string $observationCode = null,
        ?string $observationText = null,
        ?string $valueText = null,
        float|string|null $valueNumeric = null,
        ?string $unit = null,
        ?CarbonImmutable $effectiveAt = null,
    ): Observation {
        $effectiveAt ??= CarbonImmutable::now();

        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, $effectiveAt);

        return Observation::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'author_provider_id' => $authorProviderId,
            'observation_code' => $observationCode,
            'observation_text' => $observationText,
            'value_text' => $valueText,
            'value_numeric' => $valueNumeric,
            'unit' => $unit,
            'record_status' => ClinicalRecordStatus::Draft,
            'effective_at' => $effectiveAt,
        ]);
    }

    public function sign(Observation $observation): Observation
    {
        $this->versioned->assertMutable($observation, 'record_status');
        $observation->record_status = ClinicalRecordStatus::Signed;
        $observation->save();

        return $observation;
    }

    /**
     * @param  array<string, mixed>  $newAttributes
     */
    public function correct(Observation $signed, array $newAttributes): Observation
    {
        /** @var Observation $newVersion */
        $newVersion = $this->versioned->correct($signed, $newAttributes, 'record_status');

        return $newVersion;
    }
}

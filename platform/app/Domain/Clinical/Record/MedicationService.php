<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Enums\MedicationStatus;
use App\Models\Medication;
use Carbon\CarbonImmutable;

/**
 * T203/T1201 — medications ima record_status + supersedes_id (schema.sql sekcija 05), pa
 * korekcija ide kroz VersionedRecordService::correct(), isto kao clinical_notes/tooth_events.
 */
final class MedicationService
{
    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $authorProviderId,
        string $medicationText,
        ?string $encounterId = null,
        ?string $medicationCode = null,
        ?string $dosageText = null,
        MedicationStatus $status = MedicationStatus::Active,
        ?CarbonImmutable $effectiveAt = null,
    ): Medication {
        $effectiveAt ??= CarbonImmutable::now();

        ClinicalEventMetadata::assertComplete($organizationId, $authorProviderId, $effectiveAt);

        return Medication::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'encounter_id' => $encounterId,
            'author_provider_id' => $authorProviderId,
            'medication_code' => $medicationCode,
            'medication_text' => $medicationText,
            'dosage_text' => $dosageText,
            'medication_status' => $status,
            'record_status' => ClinicalRecordStatus::Draft,
            'effective_at' => $effectiveAt,
        ]);
    }

    public function sign(Medication $medication): Medication
    {
        $this->versioned->assertMutable($medication, 'record_status');
        $medication->record_status = ClinicalRecordStatus::Signed;
        $medication->save();

        return $medication;
    }

    /**
     * @param  array<string, mixed>  $newAttributes
     */
    public function correct(Medication $signed, array $newAttributes): Medication
    {
        /** @var Medication $newVersion */
        $newVersion = $this->versioned->correct($signed, $newAttributes, 'record_status');

        return $newVersion;
    }
}

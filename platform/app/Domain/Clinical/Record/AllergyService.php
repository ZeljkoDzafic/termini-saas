<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Patient\PatientAlertsSummary;
use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Models\Allergy;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;

/**
 * T203 — allergies tabela (schema.sql sekcija 05) NEMA record_status ni supersedes_id, pa nije
 * predmet VersionedRecordService (ta versioning masinerija postoji samo za tabele koje je DB
 * sema stvarno podrzava). Svaki zapis i dalje MORA imati autora (recorded_by), ordinaciju i
 * vrijeme (recorded_at) — spec.md US-03 acceptance — i validira se ovdje, ne samo NOT NULL u bazi.
 *
 * Nakon svakog upisa osvjezava se organization_patient_records.alerts_summary tako da kriticna
 * alergija odmah bude vidljiva na vrhu kartona.
 */
final class AllergyService
{
    public function __construct(
        private readonly PatientAlertsSummary $alerts = new PatientAlertsSummary,
    ) {}

    public function record(
        string $organizationId,
        string $patientIdentityId,
        string $substanceText,
        string $recordedByProviderId,
        ?string $substanceCode = null,
        ?string $criticality = null,
        ?string $reaction = null,
        string $verificationStatus = 'unconfirmed',
        ?CarbonImmutable $recordedAt = null,
    ): Allergy {
        $recordedAt ??= CarbonImmutable::now();

        ClinicalEventMetadata::assertComplete($organizationId, $recordedByProviderId, $recordedAt);

        $allergy = Allergy::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'substance_code' => $substanceCode,
            'substance_text' => $substanceText,
            'criticality' => $criticality,
            'reaction' => $reaction,
            'verification_status' => $verificationStatus,
            'recorded_by' => $recordedByProviderId,
            'recorded_at' => $recordedAt,
        ]);

        $this->refreshAlertsFor($organizationId, $patientIdentityId);

        return $allergy;
    }

    private function refreshAlertsFor(string $organizationId, string $patientIdentityId): void
    {
        $record = OrganizationPatientRecord::query()
            ->where('organization_id', $organizationId)
            ->where('patient_identity_id', $patientIdentityId)
            ->first();

        if ($record !== null) {
            $this->alerts->refresh($record);
        }
    }
}

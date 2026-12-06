<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Allergies\Pages;

use App\Domain\Clinical\Patient\PatientAlertsSummary;
use App\Filament\Practice\Resources\Allergies\AllergyResource;
use App\Models\Allergy;
use App\Models\OrganizationPatientRecord;
use Filament\Resources\Pages\EditRecord;

/**
 * tasks.md T203. Allergy nema record_status/supersedes_id (vidi Allergy modelov komentar) pa
 * direktan update NIJE u sukobu sa Ustav §4 — nema "potpisano" stanje koje bi ga sprječavalo,
 * za razliku od Medication/Condition (vidi Medications/Pages/EditMedication).
 *
 * `organization_patient_record_id` je virtuelno polje forme (vidi Schemas\AllergyForm) —
 * puni se pri otvaranju forme iz trenutnog `patient_identity_id` i prevodi nazad prije snimanja.
 * `alerts_summary` se osvježava nakon snimanja (App\Domain\Clinical\Patient\PatientAlertsSummary)
 * jer izmjena `criticality` na postojećoj alergiji mora odmah promijeniti šta je "na vrhu kartona"
 * (spec.md US-03 acceptance) — isto osvježavanje koje AllergyService::record() radi pri kreiranju.
 */
class EditAllergy extends EditRecord
{
    protected static string $resource = AllergyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // DeleteAction NAMJERNO IZOSTAVLJENA — brisanje klinickog zapisa je
            // konceptualno iskljuceno (Ustav §4), ne samo policy-blokirano. Policy uz to
            // ima delete() koji uvijek vraca false, kao druga linija odbrane.
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Allergy $record */
        $record = $this->getRecord();

        $organizationPatientRecord = OrganizationPatientRecord::query()
            ->where('patient_identity_id', $record->patient_identity_id)
            ->first();

        $data['organization_patient_record_id'] = $organizationPatientRecord?->id;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        unset($data['organization_patient_record_id']);

        if (is_string($organizationPatientRecordId)) {
            $organizationPatientRecord = OrganizationPatientRecord::query()->find($organizationPatientRecordId);
            $data['patient_identity_id'] = $organizationPatientRecord?->patient_identity_id;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Allergy $record */
        $record = $this->getRecord();

        $organizationPatientRecord = OrganizationPatientRecord::query()
            ->where('organization_id', $record->organization_id)
            ->where('patient_identity_id', $record->patient_identity_id)
            ->first();

        if ($organizationPatientRecord !== null) {
            app(PatientAlertsSummary::class)->refresh($organizationPatientRecord);
        }
    }
}

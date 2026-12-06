<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Medications\Pages;

use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Enums\MedicationStatus;
use App\Filament\Practice\Resources\Medications\MedicationResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Medication;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * tasks.md T203, Ustav §4: medications ima `record_status` (App\Domain\Clinical\Record\
 * VersionedRecordService) — direktan update je dozvoljen SAMO dok je zapis 'draft'. Ovaj resurs
 * namjerno ne gradi sign/correct radni tok (poseban zadatak), pa se ovdje samo brani imutabilnost:
 * pokušaj izmjene 'signed'/'corrected'/'entered_in_error' zapisa je vidljivo odbijen (notifikacija),
 * nikad nehvatan 500 — isti obrazac kao EmergencyDutyShifts\Pages\EditEmergencyDutyShift.
 *
 * `organization_patient_record_id` je virtuelno polje forme (vidi Schemas\MedicationForm).
 */
class EditMedication extends EditRecord
{
    protected static string $resource = MedicationResource::class;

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
        /** @var Medication $record */
        $record = $this->getRecord();

        $organizationPatientRecord = OrganizationPatientRecord::query()
            ->where('patient_identity_id', $record->patient_identity_id)
            ->first();

        $data['organization_patient_record_id'] = $organizationPatientRecord?->id;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Medication $record */
        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        $medicationStatus = $data['medication_status'] ?? null;
        $effectiveAt = $data['effective_at'] ?? null;

        $attributes = [
            'medication_text' => $data['medication_text'] ?? $record->medication_text,
            'medication_code' => $data['medication_code'] ?? null,
            'dosage_text' => $data['dosage_text'] ?? null,
            'medication_status' => is_string($medicationStatus) ? MedicationStatus::from($medicationStatus) : $record->medication_status,
            'effective_at' => is_string($effectiveAt) && $effectiveAt !== '' ? CarbonImmutable::parse($effectiveAt) : $record->effective_at,
        ];

        if (is_string($organizationPatientRecordId)) {
            $organizationPatientRecord = OrganizationPatientRecord::query()->find($organizationPatientRecordId);

            if ($organizationPatientRecord instanceof OrganizationPatientRecord) {
                $attributes['patient_identity_id'] = $organizationPatientRecord->patient_identity_id;
            }
        }

        try {
            app(VersionedRecordService::class)->update($record, $attributes, 'record_status');
        } catch (SignedRecordImmutableException) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.izmjena_odbijena_zapis_je_potpisan'))
                ->body(PracticeLang::t('practice.ui.potpisan_klinicki_zapis_se_ne_mijenja_direktno_u'))
                ->danger()
                ->send();

            throw new Halt;
        }

        return $record;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions\Pages;

use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Enums\ConditionClinicalStatus;
use App\Filament\Practice\Resources\Conditions\ConditionResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Condition;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * tasks.md T203, Ustav §4 — isti obrazac kao Medications\Pages\EditMedication: conditions ima
 * `record_status`, direktan update je dozvoljen SAMO dok je zapis 'draft'. Pokušaj izmjene
 * 'signed'/'corrected'/'entered_in_error' zapisa je vidljivo odbijen (notifikacija), nikad
 * nehvatan 500.
 */
class EditCondition extends EditRecord
{
    protected static string $resource = ConditionResource::class;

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
        /** @var Condition $record */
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
        /** @var Condition $record */
        $organizationPatientRecordId = $data['organization_patient_record_id'] ?? null;
        $clinicalStatus = $data['clinical_status'] ?? null;
        $effectiveAt = $data['effective_at'] ?? null;
        $onsetDate = $data['onset_date'] ?? null;

        $attributes = [
            'condition_text' => $data['condition_text'] ?? $record->condition_text,
            'condition_code' => $data['condition_code'] ?? null,
            'clinical_status' => is_string($clinicalStatus) ? ConditionClinicalStatus::from($clinicalStatus) : $record->clinical_status,
            'onset_date' => is_string($onsetDate) && $onsetDate !== '' ? CarbonImmutable::parse($onsetDate) : null,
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

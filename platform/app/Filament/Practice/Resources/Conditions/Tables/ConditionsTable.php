<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions\Tables;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ConditionClinicalStatus;
use App\Filament\Practice\Resources\Conditions\Schemas\ConditionForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Condition;
use App\Models\OrganizationPatientRecord;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ConditionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient_identity_id')
                    ->label(PracticeLang::t('practice.ui.karton'))
                    ->getStateUsing(fn (Condition $record): string => self::localRecordNumberFor($record)),
                TextColumn::make('condition_text')
                    ->label(PracticeLang::t('practice.ui.dijagnoza'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('clinical_status')
                    ->label(PracticeLang::t('practice.ui.klinicki_status'))
                    ->badge()
                    ->formatStateUsing(fn (ConditionClinicalStatus $state): string => ConditionForm::statusOptions()[$state->value] ?? $state->value),
                TextColumn::make('onset_date')
                    ->label(PracticeLang::t('practice.ui.pocetak'))
                    ->date('d.m.Y')
                    ->toggleable(),
                TextColumn::make('record_status')
                    ->label(PracticeLang::t('practice.ui.status_zapisa'))
                    ->badge()
                    ->color(fn (ClinicalRecordStatus $state): string => match ($state) {
                        ClinicalRecordStatus::Draft => 'gray',
                        ClinicalRecordStatus::Signed => 'success',
                        ClinicalRecordStatus::Corrected => 'warning',
                        ClinicalRecordStatus::EnteredInError => 'danger',
                    }),
                TextColumn::make('authorProvider.display_name')
                    ->label(PracticeLang::t('practice.ui.autor'))
                    ->placeholder('—'),
                TextColumn::make('effective_at')
                    ->label(PracticeLang::t('practice.ui.na_snazi_od'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('effective_at', 'desc')
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // DeleteBulkAction NAMJERNO IZOSTAVLJENA (interni security review
                    // 2026-08-04): dijagnoza je klinicki zapis, a Ustav §4 ne poznaje brisanje
                    // klinickog zapisa — isti obrazac kao ClinicalNoteResource i
                    // OrganizationPatientRecordsTable. Prije ove izmjene je Filament
                    // fail-open na nedostajuci `deleteAny` dozvoljavao ulozi bez
                    // ClinicalSign (npr. reception) da bulk-obrise cijelu evidenciju.
                ]),
            ]);
    }

    private static function localRecordNumberFor(Condition $record): string
    {
        $organizationPatientRecord = OrganizationPatientRecord::query()
            ->where('patient_identity_id', $record->patient_identity_id)
            ->first();

        $localRecordNumber = $organizationPatientRecord?->local_record_number;

        return $localRecordNumber ?? ('Karton '.Str::limit($record->patient_identity_id, 8, ''));
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Allergies\Tables;

use App\Filament\Practice\Resources\Allergies\Schemas\AllergyForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Allergy;
use App\Models\OrganizationPatientRecord;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * tasks.md T203. `criticality = 'high'` mora biti vizuelno istaknuta (spec.md US-03 acceptance —
 * ista kritična alergija koja hrani organization_patient_records.alerts_summary) — badge boja
 * `danger` za visoku, `warning` za nisku, `gray` za sve ostalo/nepoznato.
 */
class AllergiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient_identity_id')
                    ->label(PracticeLang::t('practice.ui.karton'))
                    ->getStateUsing(fn (Allergy $record): string => self::localRecordNumberFor($record)),
                TextColumn::make('substance_text')
                    ->label(PracticeLang::t('practice.ui.alergen'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('criticality')
                    ->label(PracticeLang::t('practice.ui.kriticnost'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '—' : (AllergyForm::criticalityOptions()[$state] ?? $state))
                    ->color(fn (?string $state): string => self::criticalityColor($state)),
                TextColumn::make('reaction')
                    ->label(PracticeLang::t('practice.ui.reakcija'))
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('verification_status')
                    ->label(PracticeLang::t('practice.ui.status_potvrde'))
                    ->toggleable(),
                TextColumn::make('recordedBy.display_name')
                    ->label(PracticeLang::t('practice.ui.evidentirao'))
                    ->placeholder('—'),
                TextColumn::make('recorded_at')
                    ->label(PracticeLang::t('practice.ui.evidentirano'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('recorded_at', 'desc')
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // DeleteBulkAction NAMJERNO IZOSTAVLJENA (interni security review
                    // 2026-08-04): alergija je klinicki zapis, a Ustav §4 ne poznaje brisanje
                    // klinickog zapisa — isti obrazac kao ClinicalNoteResource i
                    // OrganizationPatientRecordsTable. Prije ove izmjene je Filament
                    // fail-open na nedostajuci `deleteAny` dozvoljavao ulozi bez
                    // ClinicalSign (npr. reception) da bulk-obrise cijelu evidenciju.
                ]),
            ]);
    }

    /**
     * Javno (ne private) i izdvojeno iz closure-a namjerno — spec.md US-03 acceptance ("kritična
     * alergija na vrhu kartona") zahtijeva da UI bude iskren o tome šta je kritično, pa ovo
     * pravilo mora biti direktno testabilno bez podizanja punog Livewire/Table konteksta (vidi
     * tests/Feature/Filament/PracticeAllergyResourceTest).
     */
    public static function criticalityColor(?string $criticality): string
    {
        return match ($criticality) {
            'high' => 'danger',
            'low' => 'warning',
            default => 'gray',
        };
    }

    private static function localRecordNumberFor(Allergy $record): string
    {
        $organizationPatientRecord = OrganizationPatientRecord::query()
            ->where('patient_identity_id', $record->patient_identity_id)
            ->first();

        $localRecordNumber = $organizationPatientRecord?->local_record_number;

        return $localRecordNumber ?? ('Karton '.Str::limit($record->patient_identity_id, 8, ''));
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\ClinicalRecordStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Encounter;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * tasks.md T204. Nema bulk/delete akcija — klinicki zapisi su verzionisani i auditabilni, nema
 * brisanja (Ustav §4, isti obrazac kao ClinicalNotePolicy::delete() koji uvijek vraca false).
 * "Uredi" (EditAction) automatski postuje EncounterPolicy::update() — sakriveno/onemoguceno cim
 * je status Signed/Corrected, bez ikakve dodatne provjere ovdje (vidi klasni komentar
 * EncounterResource).
 */
class EncountersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient_identity_id')
                    ->label(PracticeLang::t('practice.ui.pacijent'))
                    ->getStateUsing(function (Encounter $record): string {
                        $identity = $record->patientIdentity;
                        $name = $identity !== null ? EncryptedBinary::decrypt($identity->legal_name_enc) : null;

                        return $name ?? '—';
                    }),
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable(),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->default('—'),
                TextColumn::make('started_at')
                    ->label(PracticeLang::t('practice.ui.pocetak'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('ended_at')
                    ->label(PracticeLang::t('practice.ui.kraj'))
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (ClinicalRecordStatus $state): string => match ($state) {
                        ClinicalRecordStatus::Draft => 'Draft',
                        ClinicalRecordStatus::Signed => 'Potpisan',
                        ClinicalRecordStatus::Corrected => 'Ispravljen',
                        ClinicalRecordStatus::EnteredInError => 'Pogrešno unesen',
                    })
                    ->color(fn (ClinicalRecordStatus $state): string => match ($state) {
                        ClinicalRecordStatus::Draft => 'gray',
                        ClinicalRecordStatus::Signed => 'success',
                        ClinicalRecordStatus::Corrected => 'warning',
                        ClinicalRecordStatus::EnteredInError => 'danger',
                    }),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}

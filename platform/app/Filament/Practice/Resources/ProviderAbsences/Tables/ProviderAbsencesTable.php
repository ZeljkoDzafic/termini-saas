<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences\Tables;

use App\Enums\AbsenceType;
use App\Enums\AbsenceVisibility;
use App\Filament\Practice\Resources\ProviderAbsences\Schemas\ProviderAbsenceForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderAbsence;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * tasks.md T1005. `absence_type` se prikazuje ONAKAV KAKAV JESTE svom osoblju ordinacije — ovo
 * NIJE cross-practice prikaz (App\Domain\Availability\CrossPracticeBusyMask, T1006, koji
 * "busy_mask_only" primjenjuje samo na TUĐE ordinacije), pa maskiranje ovdje ne bi imalo smisla.
 */
class ProviderAbsencesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('absence_type')
                    ->label(PracticeLang::t('practice.ui.vrsta'))
                    ->badge()
                    ->formatStateUsing(fn (AbsenceType $state): string => ProviderAbsenceForm::absenceTypeOptions()[$state->value] ?? $state->value),
                TextColumn::make('slot_start')
                    ->label(PracticeLang::t('practice.ui.pocetak'))
                    ->getStateUsing(fn (ProviderAbsence $record): ?string => $record->slot->start?->format('d.m.Y H:i'))
                    ->sortable(false),
                TextColumn::make('slot_end')
                    ->label(PracticeLang::t('practice.ui.kraj'))
                    ->getStateUsing(fn (ProviderAbsence $record): ?string => $record->slot->end?->format('d.m.Y H:i'))
                    ->sortable(false),
                TextColumn::make('visibility')
                    ->label(PracticeLang::t('practice.ui.vidljivost'))
                    ->badge()
                    ->color(fn (AbsenceVisibility $state): string => match ($state) {
                        AbsenceVisibility::BusyMaskOnly => 'gray',
                        AbsenceVisibility::Details => 'info',
                    })
                    ->formatStateUsing(fn (AbsenceVisibility $state): string => ProviderAbsenceForm::visibilityOptions()[$state->value] ?? $state->value),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

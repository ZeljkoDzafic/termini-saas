<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\TreatmentConsent;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class TreatmentConsentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('patientIdentity'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.ui.pacijent'))
                    ->getStateUsing(fn (TreatmentConsent $record): string => PracticeOptions::patientLabel($record->patientIdentity))
                    ->weight('semibold'),
                TextColumn::make('title')->label(PracticeLang::t('practice.consent.title'))->limit(50),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('practice.consent.status_'.$state))
                    ->color(fn (string $state): string => $state === 'signed' ? 'success' : 'warning'),
                TextColumn::make('signed_at')->label(PracticeLang::t('practice.consent.status_signed'))->dateTime('d.m.Y. H:i')->placeholder('—'),
                TextColumn::make('created_at')->label(PracticeLang::t('practice.ui.kreirano'))->since(),
            ])
            ->recordActions([ViewAction::make()]);
    }
}

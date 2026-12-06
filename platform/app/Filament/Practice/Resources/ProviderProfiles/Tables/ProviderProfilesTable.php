<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderProfile;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProviderProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('languages')
                    ->label(PracticeLang::t('practice.ui.jezici'))
                    ->getStateUsing(fn (ProviderProfile $record): string => implode(', ', $record->languages) ?: '—'),
                TextColumn::make('professional_interests')
                    ->label(PracticeLang::t('practice.ui.strucna_interesovanja'))
                    ->getStateUsing(fn (ProviderProfile $record): string => implode(', ', $record->professional_interests) ?: '—')
                    ->limit(60),
                IconColumn::make('verified_identity')
                    ->label(PracticeLang::t('practice.ui.verifikovan'))
                    ->boolean(),
                IconColumn::make('published')
                    ->label(PracticeLang::t('practice.ui.objavljen'))
                    ->boolean()
                    ->getStateUsing(fn (ProviderProfile $record): bool => $record->published_at !== null),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                // T109 — "Javni pregled" (Pages\ViewProviderProfile).
                ViewAction::make()->label(PracticeLang::t('practice.ui.javni_pregled')),
                EditAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages\Tables;

use App\Enums\LanguageProficiency;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Languages\LanguageLabel;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProviderLanguagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('language_code')
                    ->label(PracticeLang::t('practice.ui.jezik'))
                    ->formatStateUsing(fn (string $state): string => LanguageLabel::forCode($state))
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('proficiency')
                    ->label(PracticeLang::t('practice.ui.nivo_znanja'))
                    ->badge()
                    ->formatStateUsing(fn (LanguageProficiency $state): string => match ($state) {
                        LanguageProficiency::Native => 'Maternji',
                        LanguageProficiency::Fluent => 'Tečno',
                        LanguageProficiency::Professional => 'Profesionalno',
                        LanguageProficiency::Basic => 'Osnovno',
                    })
                    ->sortable(),
                IconColumn::make('verified')
                    ->label(PracticeLang::t('practice.ui.verifikovano'))
                    ->boolean(),
                IconColumn::make('public')
                    ->label(PracticeLang::t('practice.ui.javno'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

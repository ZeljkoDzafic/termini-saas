<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Organizations\Tables;

use App\Filament\Practice\Support\PracticeLang;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrganizationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('public_name')
                    ->label(PracticeLang::t('platform.javni_naziv'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('legal_name')
                    ->label(PracticeLang::t('platform.pravni_naziv'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('country_code')
                    ->label(PracticeLang::t('platform.drzava')),
                TextColumn::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('platform.kreirana'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->options([
                        'pending' => PracticeLang::t('platform.na_cekanju'),
                        'active' => PracticeLang::t('platform.aktivna'),
                        'suspended' => PracticeLang::t('platform.suspendovana'),
                    ]),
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

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderEngagement;
use Carbon\CarbonImmutable;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProviderEngagementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->searchable()
                    ->sortable()
                    ->placeholder(PracticeLang::t('practice.ui.sve_lokacije')),
                TextColumn::make('role')
                    ->label(PracticeLang::t('practice.ui.uloga'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('period')
                    ->label(PracticeLang::t('practice.ui.period'))
                    ->getStateUsing(function (ProviderEngagement $record): string {
                        $start = $record->starts_on->format('d.m.Y');
                        $end = $record->ends_on?->format('d.m.Y') ?? 'bez isteka';

                        return "{$start} – {$end}";
                    }),
                IconColumn::make('active_now')
                    ->label(PracticeLang::t('practice.ui.trenutno_aktivan'))
                    ->boolean()
                    ->getStateUsing(function (ProviderEngagement $record): bool {
                        $today = CarbonImmutable::now()->startOfDay();

                        return $record->starts_on->lte($today)
                            && ($record->ends_on === null || $record->ends_on->gte($today));
                    }),
                IconColumn::make('booking_enabled')
                    ->label(PracticeLang::t('practice.ui.zakazivanje'))
                    ->boolean(),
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

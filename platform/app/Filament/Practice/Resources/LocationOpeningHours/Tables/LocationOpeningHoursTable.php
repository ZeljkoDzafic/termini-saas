<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationOpeningHours\Tables;

use App\Filament\Practice\Resources\LocationOpeningHours\Schemas\LocationOpeningHourForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\LocationOpeningHour;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LocationOpeningHoursTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('weekday')
                    ->label(PracticeLang::t('practice.ui.dan'))
                    ->formatStateUsing(fn (int $state): string => LocationOpeningHourForm::weekdayOptions()[$state] ?? (string) $state)
                    ->sortable(),
                TextColumn::make('opens_at')
                    ->label(PracticeLang::t('practice.ui.otvara'))
                    ->time('H:i'),
                TextColumn::make('closes_at')
                    ->label(PracticeLang::t('practice.ui.zatvara'))
                    ->time('H:i'),
                TextColumn::make('effective_range')
                    ->label(PracticeLang::t('practice.ui.sezonska_varijanta'))
                    ->getStateUsing(function (LocationOpeningHour $record): string {
                        $range = $record->effective_range;

                        if ($range->start === null && $range->end === null) {
                            return 'Trajno';
                        }

                        $start = $range->start?->format('d.m.Y') ?? '…';
                        $end = $range->end?->format('d.m.Y') ?? '…';

                        return "{$start} – {$end}";
                    }),
            ])
            ->defaultSort('weekday')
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

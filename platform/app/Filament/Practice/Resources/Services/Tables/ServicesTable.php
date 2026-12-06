<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Services\Tables;

use App\Enums\BookingMode;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Catalog\ServiceCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ServicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label(PracticeLang::t('practice.ui.kategorija'))
                    ->formatStateUsing(fn (?string $state): string => (string) ServiceCategory::label($state))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('duration_min')
                    ->label(PracticeLang::t('practice.ui.trajanje'))
                    ->formatStateUsing(fn (int $state): string => $state.' min')
                    ->sortable(),
                TextColumn::make('booking_mode')
                    ->label(PracticeLang::t('practice.ui.nacin_zakazivanja'))
                    ->badge()
                    ->color(fn (BookingMode $state): string => match ($state) {
                        BookingMode::Direct => 'success',
                        BookingMode::Indirect => 'warning',
                        BookingMode::StaffOnly => 'gray',
                    })
                    ->formatStateUsing(fn (BookingMode $state): string => match ($state) {
                        BookingMode::Direct => 'Direktno',
                        BookingMode::Indirect => 'Indirektno',
                        BookingMode::StaffOnly => 'Samo osoblje',
                    }),
                IconColumn::make('public')
                    ->label(PracticeLang::t('practice.ui.javno_vidljiva'))
                    ->boolean(),
                IconColumn::make('emergency')
                    ->label(PracticeLang::t('practice.ui.hitna'))
                    ->boolean(),
                TextColumn::make('emergency_reserve_slots_per_day')
                    ->label(PracticeLang::t('practice.ui.rezervisani_hitni_termini'))
                    ->sortable(),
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

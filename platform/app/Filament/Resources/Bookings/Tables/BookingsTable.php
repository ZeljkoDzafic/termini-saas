<?php

namespace App\Filament\Resources\Bookings\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('starts_at')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('client.first_name')->label('Klijent')->formatStateUsing(fn ($record) => trim(($record->client?->first_name ?? '').' '.($record->client?->last_name ?? '')) ?: '-')->searchable(),
                TextColumn::make('service.name')->label('Usluga')->searchable(),
                TextColumn::make('staffProfile.display_name')->label('Zaposleni'),
                TextColumn::make('location.name')->label('Lokacija'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'confirmed' => 'success',
                    'requested' => 'warning',
                    'completed' => 'info',
                    'cancelled' => 'danger',
                    'no_show' => 'gray',
                    default => 'gray',
                }),
                TextColumn::make('source')->label('Izvor')->toggleable(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options([
                    'requested' => 'Requested', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No show',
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

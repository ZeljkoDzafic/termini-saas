<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Locations\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('city')
                    ->label(PracticeLang::t('practice.ui.grad'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('active')
                    ->label(PracticeLang::t('practice.ui.aktivna'))
                    ->boolean(),
                IconColumn::make('emergency_capable')
                    ->label(PracticeLang::t('practice.ui.hitni_slucajevi'))
                    ->boolean(),
                IconColumn::make('public_listed')
                    ->label(PracticeLang::t('practice.ui.javno_vidljiva'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('toggleActive')
                    ->label(fn (Location $record): string => $record->active ? 'Deaktiviraj' : 'Aktiviraj')
                    ->icon(fn (Location $record): string => $record->active ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (Location $record): string => $record->active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->action(function (Location $record): void {
                        $record->update(['active' => ! $record->active]);

                        Notification::make()
                            ->title($record->active ? 'Lokacija aktivirana' : 'Lokacija deaktivirana')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

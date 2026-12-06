<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Resources\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Resource as ResourceModel;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ResourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('resource_type')
                    ->label(PracticeLang::t('practice.ui.tip'))
                    ->badge(),
                IconColumn::make('active')
                    ->label(PracticeLang::t('practice.ui.aktivan'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('toggleActive')
                    ->label(fn (ResourceModel $record): string => $record->active ? 'Deaktiviraj' : 'Aktiviraj')
                    ->icon(fn (ResourceModel $record): string => $record->active ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (ResourceModel $record): string => $record->active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->action(function (ResourceModel $record): void {
                        $record->update(['active' => ! $record->active]);

                        Notification::make()
                            ->title($record->active ? 'Resurs aktiviran' : 'Resurs deaktiviran')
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

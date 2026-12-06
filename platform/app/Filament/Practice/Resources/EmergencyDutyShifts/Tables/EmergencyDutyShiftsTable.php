<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts\Tables;

use App\Domain\Emergency\DutyShiftService;
use App\Domain\Emergency\OverlappingDutyShiftException;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\EmergencyDutyShift;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * tasks.md T901. Publish/unpublish IDE ISKLJUČIVO kroz DutyShiftService — nikad
 * `$record->update(['published' => ...])` direktno, jer servis hvata exclusion-constraint
 * (SQLSTATE 23P01) i pretvara ga u domenski OverlappingDutyShiftException. Ovdje se taj izuzetak
 * hvata i prikazuje kao Filament notifikacija (korisnička greška), ne kao nehvatan 500.
 */
class EmergencyDutyShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slot_start')
                    ->label(PracticeLang::t('practice.ui.pocetak'))
                    ->getStateUsing(fn (EmergencyDutyShift $record): ?string => $record->slot->start?->format('d.m.Y H:i'))
                    ->sortable(false),
                TextColumn::make('slot_end')
                    ->label(PracticeLang::t('practice.ui.kraj'))
                    ->getStateUsing(fn (EmergencyDutyShift $record): ?string => $record->slot->end?->format('d.m.Y H:i'))
                    ->sortable(false),
                IconColumn::make('walk_in_only')
                    ->label(PracticeLang::t('practice.ui.samo_walk_in'))
                    ->boolean(),
                IconColumn::make('published')
                    ->label(PracticeLang::t('practice.ui.objavljena'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('togglePublished')
                    ->label(fn (EmergencyDutyShift $record): string => $record->published ? 'Povuci objavu' : 'Objavi')
                    ->icon(fn (EmergencyDutyShift $record): string => $record->published ? 'heroicon-o-eye-slash' : 'heroicon-o-megaphone')
                    ->color(fn (EmergencyDutyShift $record): string => $record->published ? 'gray' : 'success')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->action(function (EmergencyDutyShift $record): void {
                        $service = app(DutyShiftService::class);

                        if ($record->published) {
                            $service->unpublish($record);

                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.smjena_povucena_iz_javnog_rasporeda'))
                                ->success()
                                ->send();

                            return;
                        }

                        try {
                            $service->publish($record);
                        } catch (OverlappingDutyShiftException) {
                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.smjena_se_preklapa_sa_vec_objavljenom_smjenom_na'))
                                ->body(PracticeLang::t('practice.ui.objava_je_odbijena_rijesite_preklapanje_pa_pokus'))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title(PracticeLang::t('practice.ui.smjena_objavljena'))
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

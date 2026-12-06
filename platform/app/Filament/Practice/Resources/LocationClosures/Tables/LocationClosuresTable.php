<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures\Tables;

use App\Domain\Availability\ClosureService;
use App\Domain\Availability\UnresolvedAppointmentImpactException;
use App\Enums\ClosureType;
use App\Filament\Practice\Resources\LocationClosures\Schemas\LocationClosureForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\LocationClosure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * tasks.md T1003. Publish/unpublish IDE ISKLJUČIVO kroz ClosureService — nikad
 * `$record->update(['published' => ...])` direktno, jer ClosureService::publish() cuva Ustav
 * pravilo #9 (zatvaranje nikad tiho ne otkazuje potvrdjene termine): baca
 * UnresolvedAppointmentImpactException ako ima pogodjenih POTVRDJENIH termina bez donesene odluke.
 * Taj izuzetak se ovdje hvata i prikazuje kao Filament notifikacija (vidljiva korisnicka greska),
 * nikad kao nehvatan 500 — osoblje prvo mora provesti svaki pogodjeni termin kroz reschedule/
 * reassign/cancel radni tok, pa tek onda ponovo pokusati objavu.
 */
class LocationClosuresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->default('Cijela organizacija')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('closure_type')
                    ->label(PracticeLang::t('practice.ui.vrsta'))
                    ->badge()
                    ->formatStateUsing(fn (ClosureType $state): string => LocationClosureForm::closureTypeOptions()[$state->value] ?? $state->value),
                TextColumn::make('period_start')
                    ->label(PracticeLang::t('practice.ui.pocetak'))
                    ->getStateUsing(fn (LocationClosure $record): ?string => $record->period->start?->format('d.m.Y H:i'))
                    ->sortable(false),
                TextColumn::make('period_end')
                    ->label(PracticeLang::t('practice.ui.kraj'))
                    ->getStateUsing(fn (LocationClosure $record): ?string => $record->period->end?->format('d.m.Y H:i'))
                    ->sortable(false),
                IconColumn::make('blocks_booking')
                    ->label(PracticeLang::t('practice.ui.blokira_zakazivanje'))
                    ->boolean(),
                IconColumn::make('published')
                    ->label(PracticeLang::t('practice.ui.objavljeno'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('togglePublished')
                    ->label(fn (LocationClosure $record): string => $record->published ? 'Povuci objavu' : 'Objavi')
                    ->icon(fn (LocationClosure $record): string => $record->published ? 'heroicon-o-eye-slash' : 'heroicon-o-megaphone')
                    ->color(fn (LocationClosure $record): string => $record->published ? 'gray' : 'success')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->action(function (LocationClosure $record): void {
                        $service = app(ClosureService::class);

                        if ($record->published) {
                            $service->unpublish($record);

                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.zatvaranje_povuceno_iz_javnog_prikaza'))
                                ->success()
                                ->send();

                            return;
                        }

                        try {
                            $service->publish($record);
                        } catch (UnresolvedAppointmentImpactException $e) {
                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.objava_odbijena_nerazrijeseni_pogodjeni_termini'))
                                ->body(sprintf(
                                    '%d potvrđen(ih) termina je pogođeno ovim zatvaranjem i nema donesenu odluku (reschedule/reassign/cancel). Riješite ih pa pokušajte ponovo.',
                                    count($e->impactedAppointments),
                                ))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title(PracticeLang::t('practice.ui.zatvaranje_objavljeno'))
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

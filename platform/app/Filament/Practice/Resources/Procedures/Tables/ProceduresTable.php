<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Tables;

use App\Domain\Clinical\TreatmentPlan\ProcedureService;
use App\Enums\ProcedureStatus;
use App\Filament\Practice\Resources\Procedures\Schemas\ProcedureInfolist;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Procedure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use LogicException;

/**
 * tasks.md T206. Tranzicione akcije (Pokreni/Završi/Otkaži) ZOVU ISKLJUČIVO
 * App\Domain\Clinical\TreatmentPlan\ProcedureService::transition() — nikad direktan
 * `$record->update(['status' => ...])` — isti obrazac kao
 * App\Filament\Practice\Resources\TreatmentPlans\Tables\TreatmentPlansTable. Vidljivost svakog
 * dugmeta OGLEDA (ne zamjenjuje) ProcedureService::ALLOWED_TRANSITIONS — ako se grafovi ikad
 * razmimoiđu, dugme bi se pojavilo a servis bi ipak odbio prelaz preko LogicException, hvatano
 * ispod i prikazano kao notifikacija, nikad tih 500.
 */
final class ProceduresTable
{
    /**
     * @return array<string, list<ProcedureStatus>>
     */
    private static function allowedTransitions(): array
    {
        return [
            ProcedureStatus::Planned->value => [ProcedureStatus::InProgress, ProcedureStatus::Cancelled],
            ProcedureStatus::InProgress->value => [ProcedureStatus::Completed, ProcedureStatus::Cancelled],
            ProcedureStatus::Completed->value => [],
            ProcedureStatus::Cancelled->value => [],
        ];
    }

    private static function isTransitionAllowed(Procedure $record, ProcedureStatus $target): bool
    {
        return in_array($target, self::allowedTransitions()[$record->status->value] ?? [], true);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('procedure_text')
                    ->label(PracticeLang::t('practice.ui.opis_procedure'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('procedure_code')
                    ->label(PracticeLang::t('practice.ui.sifra'))
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (ProcedureStatus $state): string => ProcedureInfolist::statusLabels()[$state->value] ?? $state->value),
                TextColumn::make('treatmentPlan.title')
                    ->label(PracticeLang::t('practice.ui.plan_terapije'))
                    ->placeholder('—'),
                TextColumn::make('toothEvent.tooth_code')
                    ->label(PracticeLang::t('practice.ui.zub'))
                    ->placeholder('—'),
                TextColumn::make('authorProvider.display_name')
                    ->label(PracticeLang::t('practice.ui.autor'))
                    ->placeholder('—'),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ...self::transitionActions(),
            ])
            ->toolbarActions([
                //
            ]);
    }

    /**
     * @return list<Action>
     */
    public static function transitionActions(): array
    {
        return [
            Action::make('start')
                ->label(PracticeLang::t('practice.ui.pokreni'))
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (Procedure $record): bool => self::isTransitionAllowed($record, ProcedureStatus::InProgress))
                ->action(fn (Procedure $record) => self::transition($record, ProcedureStatus::InProgress)),
            Action::make('complete')
                ->label(PracticeLang::t('practice.ui.zavrsi'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (Procedure $record): bool => self::isTransitionAllowed($record, ProcedureStatus::Completed))
                ->action(fn (Procedure $record) => self::transition($record, ProcedureStatus::Completed)),
            Action::make('cancel')
                ->label(PracticeLang::t('practice.ui.otkazi'))
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (Procedure $record): bool => self::isTransitionAllowed($record, ProcedureStatus::Cancelled))
                ->action(fn (Procedure $record) => self::transition($record, ProcedureStatus::Cancelled)),
        ];
    }

    /**
     * Javno (ne private) da bi test sloj mogao direktno provjeriti da nevažeći prelaz (dugme za
     * njega uopšte nije vidljivo u UI-u, vidi isTransitionAllowed()) i dalje biva odbijen sa
     * notifikacijom umjesto tihog uspjeha ili 500-ke — isti kod koji zove i samo dugme.
     */
    public static function transition(Procedure $record, ProcedureStatus $target): void
    {
        try {
            app(ProcedureService::class)->transition($record, $target);
        } catch (LogicException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.prelaz_nije_dozvoljen'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(PracticeLang::t('practice.ui.status_procedure_azuriran'))
            ->success()
            ->send();
    }
}

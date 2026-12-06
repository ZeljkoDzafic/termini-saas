<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Tables;

use App\Domain\Clinical\Record\Exceptions\InvalidCorrectionStateException;
use App\Domain\Clinical\TreatmentPlan\TreatmentPlanService;
use App\Enums\ClinicalRecordStatus;
use App\Enums\TreatmentPlanStatus;
use App\Filament\Practice\Resources\TreatmentPlans\Schemas\TreatmentPlanInfolist;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\TreatmentPlan;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use LogicException;

/**
 * tasks.md T206. Tranzicione akcije (Prihvati/Pokreni/Završi/Otkaži) ZOVU ISKLJUČIVO
 * App\Domain\Clinical\TreatmentPlan\TreatmentPlanService::transition() — nikad direktan
 * `$record->update(['status' => ...])` — jer transition() provjerava ALLOWED_TRANSITIONS
 * (privatna konstanta tog servisa). Vidljivost svakog dugmeta ovdje OGLEDA (ne zamjenjuje) taj
 * isti prelazni graf, isključivo radi UI-a: ako se grafovi ikad razmimoiđu, dugme bi se pojavilo
 * a servis bi ipak odbio prelaz — to je hvatano ispod (LogicException → notifikacija), nikad tih
 * 500 ili tiho neuspješna izmjena (isti obrazac kao Tables\LocationClosuresTable "Objavi" akcija).
 *
 * "Revidiraj" (TreatmentPlanService::revise()) je vidljiva samo kad je record_status='signed' —
 * jedino stanje u kojem App\Domain\Clinical\Record\VersionedRecordService::correct() (pozvano iz
 * revise()) stvarno uspijeva (vidi TreatmentPlanAndProcedureTest komentar: ovaj domen namjerno
 * nema poseban "sign()" korak, pa je record_status='signed' ovdje jedini pouzdan signal
 * "već potpisan/prihvaćen sadržaj" na koji se korekcija odnosi).
 */
final class TreatmentPlansTable
{
    /**
     * @return array<string, list<TreatmentPlanStatus>>
     */
    private static function allowedTransitions(): array
    {
        return [
            TreatmentPlanStatus::Proposed->value => [TreatmentPlanStatus::Accepted, TreatmentPlanStatus::Cancelled],
            TreatmentPlanStatus::Accepted->value => [TreatmentPlanStatus::InProgress, TreatmentPlanStatus::Cancelled],
            TreatmentPlanStatus::InProgress->value => [TreatmentPlanStatus::Completed, TreatmentPlanStatus::Cancelled],
            TreatmentPlanStatus::Completed->value => [],
            TreatmentPlanStatus::Cancelled->value => [],
        ];
    }

    private static function isTransitionAllowed(TreatmentPlan $record, TreatmentPlanStatus $target): bool
    {
        return in_array($target, self::allowedTransitions()[$record->status->value] ?? [], true);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(PracticeLang::t('practice.ui.naziv_plana'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (TreatmentPlanStatus $state): string => TreatmentPlanInfolist::statusLabels()[$state->value] ?? $state->value),
                TextColumn::make('record_status')
                    ->label(PracticeLang::t('practice.ui.verzija'))
                    ->badge(),
                TextColumn::make('authorProvider.display_name')
                    ->label(PracticeLang::t('practice.ui.autor'))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('practice.ui.kreirano'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ...self::transitionActions(),
                self::reviseAction(),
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
            Action::make('accept')
                ->label(PracticeLang::t('practice.ui.prihvati'))
                ->icon('heroicon-o-check')
                ->color('success')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (TreatmentPlan $record): bool => self::isTransitionAllowed($record, TreatmentPlanStatus::Accepted))
                ->action(fn (TreatmentPlan $record) => self::transition($record, TreatmentPlanStatus::Accepted)),
            Action::make('start')
                ->label(PracticeLang::t('practice.ui.pokreni'))
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (TreatmentPlan $record): bool => self::isTransitionAllowed($record, TreatmentPlanStatus::InProgress))
                ->action(fn (TreatmentPlan $record) => self::transition($record, TreatmentPlanStatus::InProgress)),
            Action::make('complete')
                ->label(PracticeLang::t('practice.ui.zavrsi'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (TreatmentPlan $record): bool => self::isTransitionAllowed($record, TreatmentPlanStatus::Completed))
                ->action(fn (TreatmentPlan $record) => self::transition($record, TreatmentPlanStatus::Completed)),
            Action::make('cancel')
                ->label(PracticeLang::t('practice.ui.otkazi'))
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->requiresConfirmation()
                ->authorize('update')
                ->visible(fn (TreatmentPlan $record): bool => self::isTransitionAllowed($record, TreatmentPlanStatus::Cancelled))
                ->action(fn (TreatmentPlan $record) => self::transition($record, TreatmentPlanStatus::Cancelled)),
        ];
    }

    public static function reviseAction(): Action
    {
        return Action::make('revise')
            ->label(PracticeLang::t('practice.ui.revidiraj'))
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize('update')
            ->visible(fn (TreatmentPlan $record): bool => $record->record_status === ClinicalRecordStatus::Signed)
            ->schema([
                TextInput::make('title')
                    ->label(PracticeLang::t('practice.ui.novi_naziv'))
                    ->required()
                    ->maxLength(255),
                Textarea::make('description_note')
                    ->label(PracticeLang::t('practice.ui.novi_opis'))
                    ->rows(4),
            ])
            ->fillForm(fn (TreatmentPlan $record): array => [
                'title' => $record->title,
                'description_note' => is_string($record->description['note'] ?? null) ? $record->description['note'] : null,
            ])
            ->action(function (TreatmentPlan $record, array $data): void {
                $title = $data['title'] ?? null;
                $note = $data['description_note'] ?? null;

                try {
                    app(TreatmentPlanService::class)->revise($record, [
                        'title' => is_string($title) ? $title : $record->title,
                        'description' => ['note' => is_string($note) && $note !== '' ? $note : null],
                    ]);
                } catch (InvalidCorrectionStateException $e) {
                    Notification::make()
                        ->title(PracticeLang::t('practice.ui.revizija_nije_moguca'))
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(PracticeLang::t('practice.ui.plan_terapije_revidiran_nova_verzija_je_kreirana'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Javno (ne private) da bi test sloj mogao direktno provjeriti da nevažeći prelaz
     * (dugme za njega uopšte nije vidljivo u UI-u, vidi isTransitionAllowed()) i dalje biva
     * odbijen sa notifikacijom umjesto tihog uspjeha ili 500-ke — isti kod koji zove i samo
     * dugme, samo pozvan direktno bez prolaska kroz Livewire mount/vidljivost.
     */
    public static function transition(TreatmentPlan $record, TreatmentPlanStatus $target): void
    {
        try {
            app(TreatmentPlanService::class)->transition($record, $target);
        } catch (LogicException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.prelaz_nije_dozvoljen'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(PracticeLang::t('practice.ui.status_plana_terapije_azuriran'))
            ->success()
            ->send();
    }
}

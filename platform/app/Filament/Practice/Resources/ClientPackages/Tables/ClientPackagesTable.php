<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientPackages\Tables;

use App\Domain\Billing\Packages\PackageException;
use App\Domain\Billing\Packages\PackageService;
use App\Enums\ClientPackageStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\ClientPackage;
use App\Models\PackageRedemption;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sve radnje nad paketom idu kroz PackageService (zakljucavanje, dnevnik), nikad `$record->update()`.
 */
final class ClientPackagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('patientIdentity'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('client')
                    ->label(PracticeLang::t('practice.packages.fields.client'))
                    ->getStateUsing(fn (ClientPackage $record): string => PracticeOptions::patientLabel($record->patientIdentity))
                    ->description(fn (ClientPackage $record): string => $record->name)
                    ->weight('medium'),
                TextColumn::make('remaining')
                    ->label(PracticeLang::t('practice.packages.fields.remaining'))
                    ->getStateUsing(fn (ClientPackage $record): string => $record->sessions_remaining.' / '.$record->sessions_total)
                    ->alignEnd(),
                TextColumn::make('expires_at')
                    ->label(PracticeLang::t('practice.packages.fields.expires_at'))
                    ->dateTime('d.m.Y', PracticeOptions::timezone())
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.packages.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ClientPackageStatus $state): string => PracticeLang::t('practice.packages.status.'.$state->value))
                    ->color(fn (ClientPackageStatus $state): string => match ($state) {
                        ClientPackageStatus::Active => 'success',
                        ClientPackageStatus::Exhausted => 'gray',
                        ClientPackageStatus::Expired, ClientPackageStatus::Cancelled => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('practice.packages.fields.status'))
                    ->options(array_combine(
                        ClientPackageStatus::values(),
                        array_map(fn (ClientPackageStatus $s): string => PracticeLang::t('practice.packages.status.'.$s->value), ClientPackageStatus::cases()),
                    ))
                    ->default(ClientPackageStatus::Active->value),
            ])
            ->recordActions([
                self::history(),
                ActionGroup::make([self::restore(), self::cancel()]),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.packages.sold_nav'))
            ->emptyStateIcon('heroicon-o-ticket');
    }

    private static function history(): Action
    {
        return Action::make('history')
            ->label(PracticeLang::t('practice.packages.actions.history'))
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->modalHeading(fn (ClientPackage $record): string => $record->name)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(PracticeLang::t('practice.ledger.close'))
            ->modalContent(fn (ClientPackage $record) => view('filament.practice.partials.ledger', [
                'rows' => $record->redemptions->map(fn (PackageRedemption $row): array => [
                    'label' => PracticeLang::t('practice.packages.ledger.'.$row->type),
                    'when' => $row->created_at->setTimezone(PracticeOptions::timezone())->format('d.m.Y H:i'),
                    'note' => $row->note,
                    'change' => ($row->sessions > 0 ? '+' : '').$row->sessions,
                    'balance' => (string) $row->balance_after,
                ])->all(),
            ]));
    }

    private static function restore(): Action
    {
        return Action::make('restore')
            ->label(PracticeLang::t('practice.packages.actions.restore'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->authorize('update')
            ->visible(fn (ClientPackage $record): bool => in_array($record->status, [ClientPackageStatus::Active, ClientPackageStatus::Exhausted], true) && $record->sessions_remaining < $record->sessions_total)
            ->schema([Textarea::make('note')->label(PracticeLang::t('practice.ledger.note'))->maxLength(300)->rows(2)])
            ->action(fn (ClientPackage $record, array $data) => self::run(fn () => app(PackageService::class)->restore($record, is_string($data['note'] ?? null) ? $data['note'] : null), 'restored'));
    }

    private static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(PracticeLang::t('practice.packages.actions.cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->authorize('update')
            ->visible(fn (ClientPackage $record): bool => $record->status === ClientPackageStatus::Active)
            ->requiresConfirmation()
            ->schema([Textarea::make('note')->label(PracticeLang::t('practice.ledger.note'))->maxLength(300)->rows(2)])
            ->action(fn (ClientPackage $record, array $data) => self::run(fn () => app(PackageService::class)->cancel($record, is_string($data['note'] ?? null) ? $data['note'] : null), 'cancelled'));
    }

    /**
     * @param  \Closure(): ClientPackage  $action
     */
    private static function run(\Closure $action, string $success): void
    {
        try {
            $action();
        } catch (PackageException $e) {
            Notification::make()->title(PracticeLang::t('practice.packages.notifications.failed'))->body(PracticeLang::t('practice.packages.errors.'.$e->reason))->danger()->send();

            return;
        }

        Notification::make()->title(PracticeLang::t('practice.packages.notifications.'.$success))->success()->send();
    }
}

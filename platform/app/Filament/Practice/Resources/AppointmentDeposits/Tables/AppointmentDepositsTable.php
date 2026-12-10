<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\AppointmentDeposits\Tables;

use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Deposits\InvalidDepositTransitionException;
use App\Enums\DepositStatus;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\AppointmentDeposit;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Radnje nad depozitom idu iskljucivo kroz DepositService (stanja, racun, uplata), nikad
 * `$record->update()`.
 */
final class AppointmentDepositsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['appointment.patientIdentity', 'appointment.service']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('appointment')
                    ->label(PracticeLang::t('practice.deposits.fields.appointment'))
                    ->getStateUsing(fn (AppointmentDeposit $record): string => $record->appointment !== null ? AppointmentInfolist::when($record->appointment) : '—')
                    ->description(fn (AppointmentDeposit $record): string => PracticeOptions::patientLabel($record->appointment?->patientIdentity))
                    ->weight('medium'),
                TextColumn::make('service')
                    ->label(PracticeLang::t('practice.deposits.fields.service'))
                    ->getStateUsing(fn (AppointmentDeposit $record): ?string => $record->appointment?->service?->name)
                    ->placeholder('—'),
                TextColumn::make('amount')
                    ->label(PracticeLang::t('practice.deposits.fields.amount'))
                    ->formatStateUsing(fn (AppointmentDeposit $record): string => BillingPresenter::money($record->amount, $record->currency))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.deposits.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (DepositStatus $state): string => PracticeLang::t('practice.deposits.status.'.$state->value))
                    ->color(fn (DepositStatus $state): string => self::color($state)),
                TextColumn::make('expires_at')
                    ->label(PracticeLang::t('practice.deposits.fields.expires_at'))
                    ->dateTime('d.m. H:i', PracticeOptions::timezone())
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('paid_at')
                    ->label(PracticeLang::t('practice.deposits.fields.paid_at'))
                    ->dateTime('d.m.Y H:i', PracticeOptions::timezone())
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('practice.deposits.fields.status'))
                    ->options(array_combine(
                        DepositStatus::values(),
                        array_map(fn (DepositStatus $s): string => PracticeLang::t('practice.deposits.status.'.$s->value), DepositStatus::cases()),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::refund(),
                    self::confirmRefund(),
                    self::forfeit(),
                ]),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.deposits.nav'))
            ->emptyStateIcon('heroicon-o-receipt-refund');
    }

    private static function color(DepositStatus $status): string
    {
        return match ($status) {
            DepositStatus::Pending => 'warning',
            DepositStatus::Paid => 'info',
            DepositStatus::Applied, DepositStatus::Forfeited => 'success',
            DepositStatus::RefundPending => 'danger',
            DepositStatus::Refunded, DepositStatus::Expired => 'gray',
        };
    }

    private static function refund(): Action
    {
        return Action::make('refund')
            ->label(PracticeLang::t('practice.deposits.actions.refund'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->authorize('update')
            ->visible(fn (AppointmentDeposit $record): bool => $record->status === DepositStatus::Paid)
            ->requiresConfirmation()
            ->action(function (AppointmentDeposit $record): void {
                self::run(fn (): AppointmentDeposit => app(DepositService::class)->refund($record, 'staff'));
            });
    }

    private static function confirmRefund(): Action
    {
        return Action::make('confirm_refund')
            ->label(PracticeLang::t('practice.deposits.actions.confirm_refund'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->authorize('update')
            ->visible(fn (AppointmentDeposit $record): bool => $record->status === DepositStatus::RefundPending)
            ->requiresConfirmation()
            ->action(function (AppointmentDeposit $record): void {
                self::run(fn (): AppointmentDeposit => app(DepositService::class)->confirmManualRefund($record));
            });
    }

    private static function forfeit(): Action
    {
        return Action::make('forfeit')
            ->label(PracticeLang::t('practice.deposits.actions.forfeit'))
            ->icon('heroicon-o-lock-closed')
            ->color('gray')
            ->authorize('update')
            ->visible(fn (AppointmentDeposit $record): bool => $record->status === DepositStatus::Paid)
            ->requiresConfirmation()
            ->action(function (AppointmentDeposit $record): void {
                self::run(fn (): AppointmentDeposit => app(DepositService::class)->forfeit($record, 'staff'));
            });
    }

    /**
     * @param  \Closure(): AppointmentDeposit  $action
     */
    private static function run(\Closure $action): void
    {
        try {
            $deposit = $action();
        } catch (InvalidDepositTransitionException) {
            Notification::make()->title(PracticeLang::t('practice.deposits.notifications.failed'))->danger()->send();

            return;
        }

        $key = match ($deposit->status) {
            DepositStatus::RefundPending => 'refund_pending',
            DepositStatus::Refunded => 'refunded',
            default => 'forfeited',
        };

        Notification::make()->title(PracticeLang::t('practice.deposits.notifications.'.$key))->success()->send();
    }
}

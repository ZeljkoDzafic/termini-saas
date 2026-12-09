<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Vouchers\Tables;

use App\Domain\Billing\Vouchers\VoucherException;
use App\Domain\Billing\Vouchers\VoucherService;
use App\Enums\VoucherStatus;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Sve radnje nad bonom idu kroz VoucherService (zakljucavanje, dnevnik), nikad `$record->update()`.
 */
final class VouchersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label(PracticeLang::t('practice.vouchers.fields.code'))
                    ->formatStateUsing(fn (string $state): string => VoucherService::format($state))
                    ->fontFamily('mono')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (Voucher $record): ?string => $record->recipient_name),
                TextColumn::make('balance')
                    ->label(PracticeLang::t('practice.vouchers.fields.balance'))
                    ->formatStateUsing(fn (Voucher $record): string => BillingPresenter::money($record->balance, $record->currency).' / '.BillingPresenter::money($record->initial_amount, $record->currency))
                    ->alignEnd(),
                TextColumn::make('expires_at')
                    ->label(PracticeLang::t('practice.vouchers.fields.expires_at'))
                    ->dateTime('d.m.Y', PracticeOptions::timezone())
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.vouchers.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (VoucherStatus $state): string => PracticeLang::t('practice.vouchers.status.'.$state->value))
                    ->color(fn (VoucherStatus $state): string => match ($state) {
                        VoucherStatus::Active => 'success',
                        VoucherStatus::Redeemed => 'gray',
                        VoucherStatus::Expired, VoucherStatus::Cancelled => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('practice.vouchers.fields.status'))
                    ->options(array_combine(
                        VoucherStatus::values(),
                        array_map(fn (VoucherStatus $s): string => PracticeLang::t('practice.vouchers.status.'.$s->value), VoucherStatus::cases()),
                    )),
            ])
            ->recordActions([
                self::history(),
                ActionGroup::make([self::cancel()]),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.vouchers.nav'))
            ->emptyStateIcon('heroicon-o-gift');
    }

    private static function history(): Action
    {
        return Action::make('history')
            ->label(PracticeLang::t('practice.vouchers.actions.history'))
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->modalHeading(fn (Voucher $record): string => VoucherService::format($record->code))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(PracticeLang::t('practice.ledger.close'))
            ->modalContent(fn (Voucher $record) => view('filament.practice.partials.ledger', [
                'rows' => $record->transactions->map(fn (VoucherTransaction $row): array => [
                    'label' => PracticeLang::t('practice.vouchers.ledger.'.$row->type),
                    'when' => $row->created_at->setTimezone(PracticeOptions::timezone())->format('d.m.Y H:i'),
                    'note' => $row->note,
                    'change' => BillingPresenter::money($row->amount, $record->currency),
                    'balance' => BillingPresenter::money($row->balance_after, $record->currency),
                ])->all(),
            ]));
    }

    private static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(PracticeLang::t('practice.vouchers.actions.cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->authorize('update')
            ->visible(fn (Voucher $record): bool => $record->status === VoucherStatus::Active)
            ->requiresConfirmation()
            ->schema([Textarea::make('note')->label(PracticeLang::t('practice.ledger.note'))->maxLength(300)->rows(2)])
            ->action(function (Voucher $record, array $data): void {
                try {
                    app(VoucherService::class)->cancel($record, is_string($data['note'] ?? null) ? $data['note'] : null);
                } catch (VoucherException $e) {
                    Notification::make()->title(PracticeLang::t('practice.vouchers.notifications.failed'))->body(PracticeLang::t('practice.vouchers.errors.'.$e->reason))->danger()->send();

                    return;
                }

                Notification::make()->title(PracticeLang::t('practice.vouchers.notifications.cancelled'))->success()->send();
            });
    }
}

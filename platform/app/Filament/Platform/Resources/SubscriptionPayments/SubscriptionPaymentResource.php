<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SubscriptionPayments;

use App\Domain\Billing\Subscriptions\SubscriptionPaymentService;
use App\Filament\Platform\Resources\SubscriptionPayments\Pages\ListSubscriptionPayments;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\SubscriptionPayment;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Uplate pretplate platforme (docs/PAYMENTS.md). Rucni nalog se potvrdjuje akcijom "Oznaci placeno" (obavezna napomena, audit trag);
 * tek tada se pretplata aktivira. Tenant scope se zaobilazi (platform admin radi PREKO biznisa); odbrana je SubscriptionPaymentPolicy.
 */
class SubscriptionPaymentResource extends Resource
{
    protected static ?string $model = SubscriptionPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('subbilling.platform.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('subbilling.platform.model');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('subbilling.platform.nav');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope('tenant');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('organization.public_name')->label(PracticeLang::t('platform.biznis'))->searchable(),
                TextColumn::make('plan_code')->label(PracticeLang::t('platform.plan'))->badge(),
                TextColumn::make('driver')->label(PracticeLang::t('subbilling.platform.driver'))->badge(),
                TextColumn::make('status')->label(PracticeLang::t('platform.status'))->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('subbilling.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        SubscriptionPayment::PAID => 'success',
                        SubscriptionPayment::PENDING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('amount')
                    ->label(PracticeLang::t('subbilling.platform.amount'))
                    ->getStateUsing(fn (SubscriptionPayment $record): string => $record->amount_minor === null
                        ? '—'
                        : number_format($record->amount_minor / 100, 2, ',', '.').' '.trim((string) $record->currency)),
                TextColumn::make('reference_number')->label(PracticeLang::t('subbilling.platform.reference'))->searchable()->copyable(),
                TextColumn::make('due_on')->label(PracticeLang::t('subbilling.platform.due'))->date('d.m.Y.')->placeholder('—'),
                TextColumn::make('paid_at')->label(PracticeLang::t('subbilling.platform.paid_at'))->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(PracticeLang::t('platform.status'))->options([
                    SubscriptionPayment::PENDING => PracticeLang::t('subbilling.status.pending'),
                    SubscriptionPayment::PAID => PracticeLang::t('subbilling.status.paid'),
                    SubscriptionPayment::CANCELLED => PracticeLang::t('subbilling.status.cancelled'),
                ]),
            ])
            ->recordActions([
                Action::make('confirm_manual')
                    ->label(PracticeLang::t('subbilling.platform.confirm'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (SubscriptionPayment $record): bool => $record->driver === 'manual' && $record->status === SubscriptionPayment::PENDING)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription(PracticeLang::t('subbilling.platform.confirm_note'))
                    ->schema([
                        Textarea::make('note')->label(PracticeLang::t('subbilling.platform.note'))->required()->maxLength(500),
                    ])
                    ->action(function (SubscriptionPayment $record, array $data): void {
                        $user = Auth::user();

                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(SubscriptionPaymentService::class)->confirmManually($record, $user, is_string($data['note'] ?? null) ? $data['note'] : '');
                        } catch (InvalidArgumentException) {
                            Notification::make()->title(PracticeLang::t('subbilling.platform.confirm_failed'))->danger()->send();

                            return;
                        }

                        Notification::make()->title(PracticeLang::t('subbilling.platform.confirmed'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptionPayments::route('/'),
        ];
    }
}

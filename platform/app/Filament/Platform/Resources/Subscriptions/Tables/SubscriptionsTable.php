<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Subscriptions\Tables;

use App\Domain\Billing\Exceptions\InvalidSubscriptionTransitionException;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Subscription;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Sve promjene idu kroz SubscriptionService (ALLOWED_TRANSITIONS, validacija plana), nikad
 * `$record->update()`; ChangeAuditObserver audituje svaku izmjenu pretplate.
 */
class SubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('organization.public_name')
                    ->label(PracticeLang::t('platform.biznis'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('plan_code')
                    ->label(PracticeLang::t('platform.plan'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('practice.plans.names.'.$state)),
                TextColumn::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->badge()
                    ->formatStateUsing(fn (SubscriptionStatus $state): string => self::statusLabel($state))
                    ->color(fn (SubscriptionStatus $state): string => match ($state) {
                        SubscriptionStatus::Active => 'success',
                        SubscriptionStatus::Trialing => 'info',
                        SubscriptionStatus::PastDue => 'warning',
                        SubscriptionStatus::Cancelled => 'danger',
                    }),
                TextColumn::make('effective_plan')
                    ->label(PracticeLang::t('platform.vazeci_plan'))
                    ->getStateUsing(fn (Subscription $record): string => PracticeLang::t('practice.plans.names.'.app(EntitlementService::class)->plan($record->organization_id)->code)),
                TextColumn::make('period_end')
                    ->label(PracticeLang::t('platform.period_do'))
                    ->getStateUsing(fn (Subscription $record): ?string => $record->current_period?->end?->format('d.m.Y.'))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('platform.kreirana'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->options(array_combine(
                        SubscriptionStatus::values(),
                        array_map(fn (SubscriptionStatus $s): string => self::statusLabel($s), SubscriptionStatus::cases()),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::changePlan(),
                    self::extendTrial(),
                    self::transition('activate', 'platform.aktiviraj', 'heroicon-o-check-circle', 'success', fn (SubscriptionService $s, Subscription $r): Subscription => $s->activate($r)),
                    self::transition('past_due', 'platform.oznaci_kao_kasni', 'heroicon-o-exclamation-triangle', 'warning', fn (SubscriptionService $s, Subscription $r): Subscription => $s->markPastDue($r)),
                    self::transition('cancel', 'platform.otkazi_pretplatu', 'heroicon-o-x-circle', 'danger', fn (SubscriptionService $s, Subscription $r): Subscription => $s->cancel($r)),
                ]),
            ]);
    }

    private static function statusLabel(SubscriptionStatus $status): string
    {
        return match ($status) {
            SubscriptionStatus::Trialing => PracticeLang::t('platform.pretplata_status_trialing'),
            SubscriptionStatus::Active => PracticeLang::t('platform.pretplata_status_active'),
            SubscriptionStatus::PastDue => PracticeLang::t('platform.pretplata_status_past_due'),
            SubscriptionStatus::Cancelled => PracticeLang::t('platform.pretplata_status_cancelled'),
        };
    }

    private static function changePlan(): Action
    {
        return Action::make('change_plan')
            ->label(PracticeLang::t('platform.promijeni_plan'))
            ->icon('heroicon-o-arrows-up-down')
            ->authorize('update')
            ->fillForm(fn (Subscription $record): array => ['plan_code' => $record->plan_code])
            ->schema([
                Select::make('plan_code')
                    ->label(PracticeLang::t('platform.plan'))
                    ->options(fn (): array => self::planOptions())
                    ->required(),
            ])
            ->action(function (Subscription $record, array $data): void {
                $plan = is_string($data['plan_code'] ?? null) ? $data['plan_code'] : '';

                app(SubscriptionService::class)->changePlan($record, $plan);

                Notification::make()->title(PracticeLang::t('platform.pretplata_azurirana'))->success()->send();
            });
    }

    private static function extendTrial(): Action
    {
        return Action::make('extend_trial')
            ->label(PracticeLang::t('platform.produzi_probni_period'))
            ->icon('heroicon-o-clock')
            ->authorize('update')
            ->visible(fn (Subscription $record): bool => $record->status === SubscriptionStatus::Trialing)
            ->schema([
                TextInput::make('days')
                    ->label(PracticeLang::t('platform.broj_dana'))
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(365)
                    ->default(14)
                    ->required(),
            ])
            ->action(function (Subscription $record, array $data): void {
                $days = is_numeric($data['days'] ?? null) ? (int) $data['days'] : 0;

                app(SubscriptionService::class)->extendTrial($record, $days);

                Notification::make()->title(PracticeLang::t('platform.pretplata_azurirana'))->success()->send();
            });
    }

    /**
     * @param  \Closure(SubscriptionService, Subscription): Subscription  $apply
     */
    private static function transition(string $name, string $labelKey, string $icon, string $color, \Closure $apply): Action
    {
        return Action::make($name)
            ->label(PracticeLang::t($labelKey))
            ->icon($icon)
            ->color($color)
            ->authorize('update')
            ->requiresConfirmation()
            ->action(function (Subscription $record) use ($apply): void {
                try {
                    $apply(app(SubscriptionService::class), $record);
                } catch (InvalidSubscriptionTransitionException) {
                    Notification::make()->title(PracticeLang::t('platform.prelaz_nije_dozvoljen'))->danger()->send();

                    return;
                }

                Notification::make()->title(PracticeLang::t('platform.pretplata_azurirana'))->success()->send();
            });
    }

    /**
     * @return array<string, string>
     */
    private static function planOptions(): array
    {
        $options = [];

        foreach (array_keys(app(EntitlementService::class)->catalog()->all()) as $code) {
            $options[$code] = PracticeLang::t('practice.plans.names.'.$code);
        }

        return $options;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Vouchers\Pages;

use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Billing\Vouchers\VoucherException;
use App\Domain\Billing\Vouchers\VoucherService;
use App\Filament\Practice\Resources\Vouchers\VoucherResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\VoucherTemplate;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Set;

class ListVouchers extends ListRecords
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')
                ->label(PracticeLang::t('practice.vouchers.actions.issue'))
                ->icon('heroicon-o-plus')
                ->authorize(fn (): bool => VoucherResource::canCreate())
                ->schema([
                    Select::make('template_id')
                        ->label(PracticeLang::t('vtpl.voucher_template'))
                        ->options(fn (): array => VoucherTemplate::query()->where('active', true)->orderBy('amount')->pluck('name', 'id')->all())
                        ->live()
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            $template = is_string($state) ? VoucherTemplate::query()->whereKey($state)->first() : null;

                            if ($template instanceof VoucherTemplate) {
                                $set('amount', $template->amount);
                                $set('currency', $template->currency);

                                if ($template->validity_days !== null) {
                                    $set('expires_on', now()->addDays($template->validity_days)->toDateString());
                                }
                            }
                        }),
                    TextInput::make('amount')->label(PracticeLang::t('practice.vouchers.fields.amount'))->numeric()->minValue(0.01)->step('0.01')->required(),
                    Select::make('currency')->label(PracticeLang::t('practice.vouchers.fields.currency'))->options(['BAM' => 'KM', 'EUR' => 'EUR', 'RSD' => 'RSD', 'MKD' => 'MKD'])->default('BAM')->required(),
                    DatePicker::make('expires_on')->label(PracticeLang::t('practice.vouchers.fields.expires_at'))->native(false)->displayFormat('d.m.Y')->minDate(now()->addDay()),
                    TextInput::make('recipient_name')->label(PracticeLang::t('practice.vouchers.fields.recipient'))->maxLength(120),
                    TextInput::make('note')->label(PracticeLang::t('practice.vouchers.fields.note'))->maxLength(300),
                ])
                ->action(function (array $data): void {
                    $organizationId = app(TenantContext::class)->id();
                    $amount = is_numeric($data['amount'] ?? null) ? number_format((float) $data['amount'], 2, '.', '') : '0.00';

                    try {
                        $voucher = app(VoucherService::class)->issue(
                            (string) $organizationId,
                            $amount,
                            is_string($data['currency'] ?? null) ? $data['currency'] : 'BAM',
                            is_string($data['expires_on'] ?? null) && $data['expires_on'] !== '' ? CarbonImmutable::parse($data['expires_on'])->endOfDay() : null,
                            is_string($data['recipient_name'] ?? null) ? $data['recipient_name'] : null,
                            null,
                            is_string($data['note'] ?? null) ? $data['note'] : null,
                        );
                    } catch (FeatureNotInPlanException $e) {
                        Notification::make()->title(PracticeLang::t('practice.plans.errors.limit_title'))->body($e->getMessage())->danger()->send();

                        return;
                    } catch (VoucherException $e) {
                        Notification::make()->title(PracticeLang::t('practice.vouchers.notifications.failed'))->body(PracticeLang::t('practice.vouchers.errors.'.$e->reason))->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title(PracticeLang::t('practice.vouchers.notifications.issued', ['code' => VoucherService::format($voucher->code)]))
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }
}

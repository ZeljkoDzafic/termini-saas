<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Pages;

use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InvoiceActions::recordPayment(),
            ActionGroup::make([InvoiceActions::redeemVoucher(), InvoiceActions::redeemPackage()])
                ->label(PracticeLang::t('practice.vouchers.actions.redeem_group'))
                ->icon('heroicon-o-gift')
                ->color('gray')
                ->button(),
            ActionGroup::make([InvoiceActions::installmentPlan(), InvoiceActions::clearInstallmentPlan()])
                ->label(PracticeLang::t('practice.billing.installments.title'))
                ->icon('heroicon-o-calendar-days')
                ->button()
                ->color('gray'),
            InvoiceActions::retryFiscalization(),
            InvoiceActions::fiscalNudge(),
            ActionGroup::make([InvoiceActions::fiscalReceipt(), InvoiceActions::fiscalCopy(), InvoiceActions::fiscalRefund()])
                ->label(PracticeLang::t('practice.fiscal.group'))
                ->icon('heroicon-o-receipt-percent')
                ->button()
                ->color('gray'),
            InvoiceActions::void(),
        ];
    }
}

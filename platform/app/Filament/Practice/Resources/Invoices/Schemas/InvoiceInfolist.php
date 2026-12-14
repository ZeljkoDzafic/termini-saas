<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Schemas;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Installments\InstallmentPlanService;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\FiscalInvoiceState;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Invoice;
use App\Models\PatientIdentity;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(4)
                ->schema([
                    TextEntry::make('number')
                        ->label(PracticeLang::t('practice.billing.fields.number'))
                        ->getStateUsing(fn (Invoice $record): string => BillingPresenter::number($record))
                        ->fontFamily('mono'),
                    TextEntry::make('patient')
                        ->label(PracticeLang::t('practice.billing.fields.patient'))
                        ->getStateUsing(fn (Invoice $record): string => PracticeOptions::patientLabel(PatientIdentity::query()->find($record->patient_identity_id))),
                    TextEntry::make('issued')
                        ->label(PracticeLang::t('practice.billing.fields.issued_at'))
                        ->getStateUsing(fn (Invoice $record): string => $record->issued_at?->setTimezone(PracticeOptions::timezone())->format('d.m.Y H:i') ?? '—'),
                    TextEntry::make('status')
                        ->label(PracticeLang::t('practice.billing.fields.status'))
                        ->badge()
                        ->formatStateUsing(fn (InvoiceStatus $state): string => BillingPresenter::statusLabel($state))
                        ->color(fn (InvoiceStatus $state): string => BillingPresenter::statusColor($state)),
                    TextEntry::make('total')
                        ->label(PracticeLang::t('practice.billing.fields.total'))
                        ->getStateUsing(fn (Invoice $record): string => BillingPresenter::money($record->total_amount, $record->currency))
                        ->size('lg')
                        ->weight('bold'),
                    TextEntry::make('paid')
                        ->label(PracticeLang::t('practice.billing.fields.paid'))
                        ->getStateUsing(fn (Invoice $record): string => BillingPresenter::money(CollectPaymentService::paidAmount($record), $record->currency))
                        ->size('lg')
                        ->color('success'),
                    TextEntry::make('balance')
                        ->label(PracticeLang::t('practice.billing.fields.balance'))
                        ->getStateUsing(fn (Invoice $record): string => BillingPresenter::money(CollectPaymentService::balance($record), $record->currency))
                        ->size('lg')
                        ->color(fn (Invoice $record): string => bccomp(CollectPaymentService::balance($record), '0', 2) > 0 ? 'danger' : 'gray'),
                    TextEntry::make('fiscal_receipt_number')
                        ->label(PracticeLang::t('practice.billing.fields.fiscal_number'))
                        ->placeholder('—'),
                ]),
            Section::make(PracticeLang::t('practice.fiscal.invoice_section'))
                ->visible(fn (Invoice $record): bool => FiscalInvoiceState::for($record) !== null)
                ->columns(2)
                ->schema([
                    TextEntry::make('fiscal_state')
                        ->label(PracticeLang::t('practice.fiscal.invoice_state'))
                        ->badge()
                        ->getStateUsing(fn (Invoice $record): string => PracticeLang::t('practice.fiscal.state.'.(FiscalInvoiceState::for($record)['state'] ?? 'waiting')))
                        ->color(fn (Invoice $record): string => match (FiscalInvoiceState::for($record)['state'] ?? 'waiting') {
                            FiscalInvoiceState::FISCALIZED => 'success',
                            FiscalInvoiceState::FAILED => 'danger',
                            default => 'warning',
                        }),
                    TextEntry::make('fiscal_reason')
                        ->label(PracticeLang::t('practice.fiscal.invoice_reason'))
                        ->getStateUsing(fn (Invoice $record): ?string => ($state = FiscalInvoiceState::for($record)) !== null && $state['state'] !== FiscalInvoiceState::FISCALIZED && $state['state'] !== FiscalInvoiceState::TRAINING
                            ? FiscalInvoiceState::reasonLabel($state['reason'])
                            : null)
                        ->placeholder('—'),
                ]),
            Section::make(PracticeLang::t('practice.billing.installments.title'))
                ->visible(fn (Invoice $record): bool => $record->installments()->exists())
                ->schema([
                    ViewEntry::make('installment_schedule')
                        ->hiddenLabel()
                        ->view('filament.practice.invoices.installments')
                        ->viewData(fn (Invoice $record): array => [
                            'rows' => app(InstallmentPlanService::class)->schedule($record, CarbonImmutable::now(PracticeOptions::timezone())->startOfDay()),
                            'currency' => $record->currency,
                        ]),
                ]),
            Section::make(PracticeLang::t('practice.billing.fields.payments'))
                ->schema([
                    TextEntry::make('payment_list')
                        ->hiddenLabel()
                        ->getStateUsing(fn (Invoice $record): array => self::paymentLines($record))
                        ->listWithLineBreaks()
                        ->placeholder('—'),
                ]),
        ]);
    }

    /**
     * @return list<string>
     */
    private static function paymentLines(Invoice $invoice): array
    {
        $lines = [];

        foreach (Payment::query()->where('invoice_id', $invoice->id)->where('status', PaymentStatus::Completed->value)->orderBy('paid_at')->get() as $payment) {
            $lines[] = sprintf(
                '%s · %s · %s',
                $payment->paid_at?->setTimezone(PracticeOptions::timezone())->format('d.m.Y H:i') ?? '—',
                BillingPresenter::methodLabel($payment->method),
                BillingPresenter::money($payment->amount, $payment->currency),
            );
        }

        return $lines;
    }
}

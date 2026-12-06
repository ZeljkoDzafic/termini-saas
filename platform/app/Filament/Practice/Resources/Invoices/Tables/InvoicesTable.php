<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Tables;

use App\Domain\Billing\CollectPaymentService;
use App\Enums\InvoiceStatus;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Invoice;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('patientIdentity'))
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(PracticeLang::t('practice.billing.fields.number'))
                    ->getStateUsing(fn (Invoice $record): string => BillingPresenter::number($record))
                    ->fontFamily('mono')
                    ->color('gray'),
                TextColumn::make('issued_at')
                    ->label(PracticeLang::t('practice.billing.fields.issued_at'))
                    ->dateTime('d.m.Y', PracticeOptions::timezone())
                    ->sortable(),
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.billing.fields.patient'))
                    ->getStateUsing(fn (Invoice $record): string => PracticeOptions::patientLabel($record->patientIdentity))
                    ->weight('medium'),
                TextColumn::make('total_amount')
                    ->label(PracticeLang::t('practice.billing.fields.total'))
                    ->formatStateUsing(fn (Invoice $record): string => BillingPresenter::money($record->total_amount, $record->currency))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('balance')
                    ->label(PracticeLang::t('practice.billing.fields.balance'))
                    ->getStateUsing(fn (Invoice $record): string => BillingPresenter::money(CollectPaymentService::balance($record), $record->currency))
                    ->color(fn (Invoice $record): string => in_array($record->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true) ? 'danger' : 'gray')
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.billing.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (InvoiceStatus $state): string => BillingPresenter::statusLabel($state))
                    ->color(fn (InvoiceStatus $state): string => BillingPresenter::statusColor($state)),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                InvoiceActions::recordPayment(),
            ])
            ->emptyStateHeading(PracticeLang::t('practice.billing.empty'))
            ->emptyStateIcon('heroicon-o-banknotes');
    }
}

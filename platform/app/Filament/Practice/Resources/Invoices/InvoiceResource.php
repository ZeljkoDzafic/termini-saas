<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices;

use App\Enums\InvoiceStatus;
use App\Filament\Practice\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Practice\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Practice\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Practice\Resources\Invoices\Schemas\InvoiceInfolist;
use App\Filament\Practice\Resources\Invoices\Tables\InvoicesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Invoice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder as QueryBuilder;
use UnitEnum;

/**
 * Racuni (spec 002 PX-05). Nema Edit stranice: racun se ne uredjuje, nego placa (CollectPayment-
 * Service) ili stornira. Pristup: InvoicePolicy (billing.read / billing.manage).
 */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.billing.invoices.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.billing.invoices.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.billing.invoices.plural');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Overdue->value])
            // Racun depozita koji ceka ishod nije dug klijenta.
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('appointment_deposits')
                ->whereColumn('appointment_deposits.invoice_id', 'invoices.id')
                ->whereIn('appointment_deposits.status', ['pending', 'paid', 'refund_pending']))
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return PracticeLang::t('practice.billing.tabs.unpaid');
    }

    public static function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return InvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}

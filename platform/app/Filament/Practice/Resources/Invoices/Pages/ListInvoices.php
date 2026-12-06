<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->icon('heroicon-o-plus')];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'unpaid' => Tab::make(PracticeLang::t('practice.billing.tabs.unpaid'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Overdue->value])),
            'paid' => Tab::make(PracticeLang::t('practice.billing.tabs.paid'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', InvoiceStatus::Paid->value)),
            'void' => Tab::make(PracticeLang::t('practice.billing.tabs.void'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', InvoiceStatus::Void->value)),
            'all' => Tab::make(PracticeLang::t('practice.billing.tabs.all')),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Pages;

use App\Domain\Inventory\InventoryService;
use App\Filament\Practice\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Practice\Resources\InventoryItems\Schemas\InventoryItemForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\InventoryMovement;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListInventoryItems extends ListRecords
{
    protected static string $resource = InventoryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reorder')
                ->label(PracticeLang::t('practice.inventory.actions.reorder'))
                ->icon('heroicon-o-arrow-down-on-square')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->reorderCsv()),
            CreateAction::make(),
        ];
    }

    public function getSubheading(): ?string
    {
        $expiring = app(InventoryService::class)->expiring();

        if ($expiring->isEmpty()) {
            return null;
        }

        return PracticeLang::t('practice.inventory.expiring_notice', [
            'items' => $expiring->take(4)->map(fn (InventoryMovement $m): string => ($m->item->name ?? '?').' ('.$m->expires_on?->format('d.m.Y').')')->join(', '),
        ]);
    }

    private function reorderCsv(): StreamedResponse
    {
        $rows = app(InventoryService::class)->reorderList();
        $units = InventoryItemForm::units();

        return response()->streamDownload(function () use ($rows, $units): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                PracticeLang::t('practice.inventory.fields.name'), PracticeLang::t('practice.inventory.fields.supplier'), PracticeLang::t('practice.inventory.fields.sku'),
                PracticeLang::t('practice.inventory.fields.quantity'), PracticeLang::t('practice.inventory.fields.min_quantity'), PracticeLang::t('practice.inventory.fields.suggested'), PracticeLang::t('practice.inventory.fields.unit'),
            ], ';');

            foreach ($rows as $row) {
                $i = $row['item'];
                fputcsv($out, [$i->name, $i->supplier, $i->sku, (string) $i->quantity, (string) $i->min_quantity, $row['suggested'], $units[$i->unit] ?? $i->unit], ';');
            }

            fclose($out);
        }, 'narudzba-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

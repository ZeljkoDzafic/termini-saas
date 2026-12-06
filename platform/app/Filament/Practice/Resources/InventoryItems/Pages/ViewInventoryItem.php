<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Pages;

use App\Filament\Practice\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Practice\Resources\InventoryItems\Schemas\InventoryItemForm;
use App\Filament\Practice\Resources\InventoryItems\Tables\InventoryActions;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ViewInventoryItem extends ViewRecord
{
    protected static string $resource = InventoryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [InventoryActions::use(), InventoryActions::receive(), InventoryActions::waste(), InventoryActions::count(), EditAction::make()];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('quantity')->label(PracticeLang::t('practice.inventory.fields.quantity'))->size('lg')->weight('bold')
                    ->formatStateUsing(fn (InventoryItem $record): string => rtrim(rtrim((string) $record->quantity, '0'), '.').' '.(InventoryItemForm::units()[$record->unit] ?? $record->unit))
                    ->color(fn (InventoryItem $record): string => (float) $record->min_quantity > 0 && $record->isLow() ? 'danger' : 'success'),
                TextEntry::make('min_quantity')->label(PracticeLang::t('practice.inventory.fields.min_quantity')),
                TextEntry::make('category')->label(PracticeLang::t('practice.inventory.fields.category'))->formatStateUsing(fn (string $state): string => InventoryItemForm::categories()[$state] ?? $state),
                TextEntry::make('supplier')->label(PracticeLang::t('practice.inventory.fields.supplier'))->placeholder('—'),
            ]),
            Section::make(PracticeLang::t('practice.inventory.movements'))->schema([
                View::make('filament.practice.inventory-movements')->viewData(fn (InventoryItem $record): array => [
                    'movements' => InventoryMovement::query()->where('item_id', $record->id)->latest('created_at')->limit(100)->get(),
                    'tz' => PracticeOptions::timezone(),
                ]),
            ]),
        ]);
    }
}

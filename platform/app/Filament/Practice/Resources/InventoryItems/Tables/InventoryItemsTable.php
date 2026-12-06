<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Tables;

use App\Domain\Inventory\InventoryService;
use App\Filament\Practice\Resources\InventoryItems\Schemas\InventoryItemForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\InventoryItem;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class InventoryItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(PracticeLang::t('practice.inventory.fields.name'))->searchable()->sortable()->weight('medium')
                    ->description(fn (InventoryItem $r): ?string => $r->supplier),
                TextColumn::make('category')->label(PracticeLang::t('practice.inventory.fields.category'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => InventoryItemForm::categories()[$state] ?? $state),
                TextColumn::make('quantity')->label(PracticeLang::t('practice.inventory.fields.quantity'))->sortable()
                    ->formatStateUsing(fn (InventoryItem $r): string => rtrim(rtrim((string) $r->quantity, '0'), '.').' '.(InventoryItemForm::units()[$r->unit] ?? $r->unit))
                    ->color(fn (InventoryItem $r): ?string => (float) $r->min_quantity > 0 && $r->isLow() ? 'danger' : null)
                    ->weight(fn (InventoryItem $r): ?string => (float) $r->min_quantity > 0 && $r->isLow() ? 'bold' : null),
                TextColumn::make('min_quantity')->label(PracticeLang::t('practice.inventory.fields.min_quantity'))
                    ->formatStateUsing(fn (InventoryItem $r): string => rtrim(rtrim((string) $r->min_quantity, '0'), '.'))->toggleable(),
                TextColumn::make('value')->label(PracticeLang::t('practice.inventory.fields.value'))
                    ->getStateUsing(fn (InventoryItem $r): ?string => $r->unit_cost !== null ? bcmul(InventoryService::num($r->quantity), InventoryService::num($r->unit_cost), 2) : null)
                    ->numeric(2)->placeholder('—')->toggleable(),
            ])
            ->filters([
                Filter::make('low')->label(PracticeLang::t('practice.inventory.filters.low'))
                    ->query(fn (Builder $q): Builder => $q->whereColumn('quantity', '<=', 'min_quantity')->where('min_quantity', '>', 0)),
                SelectFilter::make('category')->label(PracticeLang::t('practice.inventory.fields.category'))->options(fn (): array => InventoryItemForm::categories()),
                TernaryFilter::make('active')->label(PracticeLang::t('practice.inventory.fields.active'))->default(true),
            ])
            ->recordActions([
                InventoryActions::use(),
                ActionGroup::make([InventoryActions::receive(), InventoryActions::waste(), InventoryActions::count(), ViewAction::make(), EditAction::make()]),
            ]);
    }
}

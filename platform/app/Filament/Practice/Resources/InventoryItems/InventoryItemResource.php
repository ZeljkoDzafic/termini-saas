<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems;

use App\Filament\Practice\Resources\InventoryItems\Pages\CreateInventoryItem;
use App\Filament\Practice\Resources\InventoryItems\Pages\EditInventoryItem;
use App\Filament\Practice\Resources\InventoryItems\Pages\ListInventoryItems;
use App\Filament\Practice\Resources\InventoryItems\Pages\ViewInventoryItem;
use App\Filament\Practice\Resources\InventoryItems\Schemas\InventoryItemForm;
use App\Filament\Practice\Resources\InventoryItems\Tables\InventoryItemsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\InventoryItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Inventar i repromaterijal ordinacije: stanje, prijem sa lotom i rokom, potrosnja, otpis, popis,
 * niska zaliha i lista za narudzbu. Stanje mijenja samo InventoryService.
 */
class InventoryItemResource extends Resource
{
    protected static ?string $model = InventoryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?string $slug = 'inventar';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.inventory.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.inventory.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.inventory.nav');
    }

    public static function getNavigationBadge(): ?string
    {
        $low = InventoryItem::query()->where('active', true)->whereColumn('quantity', '<=', 'min_quantity')->where('min_quantity', '>', 0)->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return InventoryItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InventoryItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryItems::route('/'),
            'create' => CreateInventoryItem::route('/create'),
            'view' => ViewInventoryItem::route('/{record}'),
            'edit' => EditInventoryItem::route('/{record}/edit'),
        ];
    }
}

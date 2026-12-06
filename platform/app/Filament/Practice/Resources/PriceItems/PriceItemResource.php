<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems;

use App\Filament\Practice\Resources\PriceItems\Pages\CreatePriceItem;
use App\Filament\Practice\Resources\PriceItems\Pages\EditPriceItem;
use App\Filament\Practice\Resources\PriceItems\Pages\ListPriceItems;
use App\Filament\Practice\Resources\PriceItems\Schemas\PriceItemForm;
use App\Filament\Practice\Resources\PriceItems\Tables\PriceItemsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\PriceItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Cjenovnik ordinacije (db/schema.sql price_items, spec 002 PX-05). Pristup: PriceItemPolicy
 * (billing.read / billing.manage). Stavka se ne brise nego deaktivira; izmjene audituje
 * ChangeAuditObserver.
 */
class PriceItemResource extends Resource
{
    protected static ?string $model = PriceItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.billing.price_items.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.billing.price_items.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.billing.price_items.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return PriceItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PriceItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceItems::route('/'),
            'create' => CreatePriceItem::route('/create'),
            'edit' => EditPriceItem::route('/{record}/edit'),
        ];
    }
}

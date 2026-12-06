<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\InventoryItem;
use App\Models\Location;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Sifarnik artikla. Kolicina se NE unosi ovdje: pocetno stanje je prvi prijem (dnevnik).
 */
final class InventoryItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(PracticeLang::t('practice.inventory.fields.name'))->required()->maxLength(160)->columnSpanFull(),
                Select::make('category')->label(PracticeLang::t('practice.inventory.fields.category'))->options(self::categories())->default('consumable')->required(),
                Select::make('unit')->label(PracticeLang::t('practice.inventory.fields.unit'))->options(self::units())->default('pcs')->required(),
                TextInput::make('min_quantity')->label(PracticeLang::t('practice.inventory.fields.min_quantity'))->helperText(PracticeLang::t('practice.inventory.hints.min_quantity'))->numeric()->minValue(0)->default(0)->required(),
                TextInput::make('unit_cost')->label(PracticeLang::t('practice.inventory.fields.unit_cost'))->numeric()->minValue(0),
                TextInput::make('supplier')->label(PracticeLang::t('practice.inventory.fields.supplier'))->maxLength(120),
                TextInput::make('sku')->label(PracticeLang::t('practice.inventory.fields.sku'))->maxLength(60),
                Select::make('location_id')->label(PracticeLang::t('practice.inventory.fields.location'))->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())->placeholder(PracticeLang::t('practice.inventory.all_locations')),
                Toggle::make('active')->label(PracticeLang::t('practice.inventory.fields.active'))->default(true),
            ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return array_combine(InventoryItem::CATEGORIES, array_map(fn (string $c): string => PracticeLang::t('practice.inventory.categories.'.$c), InventoryItem::CATEGORIES));
    }

    /**
     * @return array<string, string>
     */
    public static function units(): array
    {
        return array_combine(InventoryItem::UNITS, array_map(fn (string $u): string => PracticeLang::t('practice.inventory.units.'.$u), InventoryItem::UNITS));
    }
}

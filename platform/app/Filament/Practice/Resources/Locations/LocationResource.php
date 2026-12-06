<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Locations;

use App\Filament\Practice\Resources\Locations\Pages\CreateLocation;
use App\Filament\Practice\Resources\Locations\Pages\EditLocation;
use App\Filament\Practice\Resources\Locations\Pages\ListLocations;
use App\Filament\Practice\Resources\Locations\Schemas\LocationForm;
use App\Filament\Practice\Resources\Locations\Tables\LocationsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Location;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T101 — organizacije, lokacije, stolice i oprema. Tenant-scoping dolazi iz
 * Location::BelongsToTenant (Eloquent global scope, ergonomija) — stvarna odbrana je
 * App\Policies\LocationPolicy + RLS, ovaj resurs ih ne zaobilazi (nema withoutTenantScope).
 */
class LocationResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_lokacija');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_lokacije');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.lokacije');
    }

    protected static ?string $model = Location::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return LocationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'create' => CreateLocation::route('/create'),
            'edit' => EditLocation::route('/{record}/edit'),
        ];
    }
}

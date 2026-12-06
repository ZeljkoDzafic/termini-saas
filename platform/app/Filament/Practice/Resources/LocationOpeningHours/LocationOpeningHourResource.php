<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationOpeningHours;

use App\Filament\Practice\Resources\LocationOpeningHours\Pages\CreateLocationOpeningHour;
use App\Filament\Practice\Resources\LocationOpeningHours\Pages\EditLocationOpeningHour;
use App\Filament\Practice\Resources\LocationOpeningHours\Pages\ListLocationOpeningHours;
use App\Filament\Practice\Resources\LocationOpeningHours\Schemas\LocationOpeningHourForm;
use App\Filament\Practice\Resources\LocationOpeningHours\Tables\LocationOpeningHoursTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\LocationOpeningHour;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T1001 — Filament "Practice" panel CRUD za sedmično radno vrijeme lokacije
 * (App\Models\LocationOpeningHour), na vrh već testirane resolver logike
 * (App\Domain\Availability\OpeningHoursResolver — vidi IntervalPropertyTest). Tenant-scoping
 * dolazi iz LocationOpeningHour::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\LocationOpeningHourPolicy + RLS, isti obrazac kao Locations\LocationResource.
 */
class LocationOpeningHourResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.radno_vrijeme');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.termin_radnog_vremena');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.termini_radnog_vremena');
    }

    protected static ?string $model = LocationOpeningHour::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return LocationOpeningHourForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationOpeningHoursTable::configure($table);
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
            'index' => ListLocationOpeningHours::route('/'),
            'create' => CreateLocationOpeningHour::route('/create'),
            'edit' => EditLocationOpeningHour::route('/{record}/edit'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures;

use App\Filament\Practice\Resources\LocationClosures\Pages\CreateLocationClosure;
use App\Filament\Practice\Resources\LocationClosures\Pages\EditLocationClosure;
use App\Filament\Practice\Resources\LocationClosures\Pages\ListLocationClosures;
use App\Filament\Practice\Resources\LocationClosures\Schemas\LocationClosureForm;
use App\Filament\Practice\Resources\LocationClosures\Tables\LocationClosuresTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\LocationClosure;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T1003 — Filament "Practice" panel resurs za zatvaranja lokacije/organizacije
 * (App\Domain\Availability\ClosureService). Tenant-scoping dolazi iz
 * LocationClosure::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\LocationClosurePolicy + RLS, isti obrazac kao Locations\LocationResource. Objava
 * (publish/unpublish) NIKAD ne ide direktno na Eloquent — uvijek kroz ClosureService, jer
 * ClosureService::publish() cuva Ustav pravilo #9 (zatvaranje nikad tiho ne otkazuje potvrdjene
 * termine) preko UnresolvedAppointmentImpactException — vidi Tables\LocationClosuresTable.
 */
class LocationClosureResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.neradni_dani');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.neradni_dan');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.neradni_dani_80');
    }

    protected static ?string $model = LocationClosure::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return LocationClosureForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationClosuresTable::configure($table);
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
            'index' => ListLocationClosures::route('/'),
            'create' => CreateLocationClosure::route('/create'),
            'edit' => EditLocationClosure::route('/{record}/edit'),
        ];
    }
}

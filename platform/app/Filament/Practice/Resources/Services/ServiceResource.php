<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Services;

use App\Filament\Practice\Resources\Services\Pages\CreateService;
use App\Filament\Practice\Resources\Services\Pages\EditService;
use App\Filament\Practice\Resources\Services\Pages\ListServices;
use App\Filament\Practice\Resources\Services\Schemas\ServiceForm;
use App\Filament\Practice\Resources\Services\Tables\ServicesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Service;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T301 — katalog usluga (naziv, trajanje, buffer, booking_mode,
 * emergency_reserve_slots_per_day). Tenant-scoping dolazi iz Service::BelongsToTenant (Eloquent
 * global scope, ergonomija) — stvarna odbrana je App\Policies\ServicePolicy + RLS, ovaj resurs ih
 * ne zaobilazi (nema withoutTenantScope), isti obrazac kao LocationResource.
 */
class ServiceResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_usluga');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_usluge');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.usluge');
    }

    protected static ?string $model = Service::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return ServiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ServicesTable::configure($table);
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
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
        ];
    }
}

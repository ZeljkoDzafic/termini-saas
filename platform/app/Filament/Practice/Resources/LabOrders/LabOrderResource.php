<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders;

use App\Filament\Practice\Resources\LabOrders\Pages\CreateLabOrder;
use App\Filament\Practice\Resources\LabOrders\Pages\ListLabOrders;
use App\Filament\Practice\Resources\LabOrders\Pages\ViewLabOrder;
use App\Filament\Practice\Resources\LabOrders\Schemas\LabOrderForm;
use App\Filament\Practice\Resources\LabOrders\Tables\LabOrdersTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\LabOrder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Radni nalozi zubotehnickoj laboratoriji (spec 002 PX-18).
 */
class LabOrderResource extends Resource
{
    protected static ?string $model = LabOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'laboratorija';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.lab.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.lab.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.lab.nav');
    }

    public static function getNavigationBadge(): ?string
    {
        $ready = LabOrder::query()->where('status', 'ready')->count();

        return $ready > 0 ? (string) $ready : null;
    }

    public static function form(Schema $schema): Schema
    {
        return LabOrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LabOrdersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLabOrders::route('/'),
            'create' => CreateLabOrder::route('/create'),
            'view' => ViewLabOrder::route('/{record}'),
        ];
    }
}

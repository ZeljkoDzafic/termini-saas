<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ServicePackages;

use App\Filament\Practice\Resources\ServicePackages\Pages\CreateServicePackage;
use App\Filament\Practice\Resources\ServicePackages\Pages\EditServicePackage;
use App\Filament\Practice\Resources\ServicePackages\Pages\ListServicePackages;
use App\Filament\Practice\Resources\ServicePackages\Schemas\ServicePackageForm;
use App\Filament\Practice\Resources\ServicePackages\Tables\ServicePackagesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ServicePackage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Ponuda paketa termina (T-09): npr. 5 termina za cijenu 4. Pristup: ServicePackagePolicy
 * (billing.read / billing.manage). Ponuda se ne brise nego deaktivira; prodaja ide kroz PackageService.
 */
class ServicePackageResource extends Resource
{
    protected static ?string $model = ServicePackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'paketi';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.packages.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.packages.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.packages.nav');
    }

    public static function form(Schema $schema): Schema
    {
        return ServicePackageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ServicePackagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServicePackages::route('/'),
            'create' => CreateServicePackage::route('/create'),
            'edit' => EditServicePackage::route('/{record}/edit'),
        ];
    }
}

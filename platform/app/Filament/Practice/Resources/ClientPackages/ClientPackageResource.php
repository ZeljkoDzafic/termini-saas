<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientPackages;

use App\Filament\Practice\Resources\ClientPackages\Pages\ListClientPackages;
use App\Filament\Practice\Resources\ClientPackages\Tables\ClientPackagesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ClientPackage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Prodani paketi (T-09): stanje, historija iskoristenja, korekcija i otkazivanje. Paket nastaje
 * isključivo prodajom iz ponude (PackageService), pa nema Create ni Edit.
 */
class ClientPackageResource extends Resource
{
    protected static ?string $model = ClientPackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'prodani-paketi';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.packages.sold_nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.packages.sold_label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.packages.sold_nav');
    }

    public static function table(Table $table): Table
    {
        return ClientPackagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientPackages::route('/'),
        ];
    }
}

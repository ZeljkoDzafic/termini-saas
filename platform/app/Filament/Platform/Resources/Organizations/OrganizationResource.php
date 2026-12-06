<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Organizations;

use App\Filament\Platform\Resources\Organizations\Pages\CreateOrganization;
use App\Filament\Platform\Resources\Organizations\Pages\EditOrganization;
use App\Filament\Platform\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Platform\Resources\Organizations\Schemas\OrganizationForm;
use App\Filament\Platform\Resources\Organizations\Tables\OrganizationsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * tasks.md T005: platform admin resurs za organizacije (tenant korijen). Organization NEMA
 * organization_id (nije tenant-owned, ona JESTE tenant) — nema BelongsToTenant scope da se
 * zaobiđe, `App\Policies\OrganizationPolicy` je jedina odbrana (samo `is_platform_admin`).
 */
class OrganizationResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.ordinacije');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_ordinacija');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_ordinacije');
    }

    protected static ?string $model = Organization::class;

    protected static ?string $recordTitleAttribute = 'public_name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function form(Schema $schema): Schema
    {
        return OrganizationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrganizationsTable::configure($table);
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
            'index' => ListOrganizations::route('/'),
            'create' => CreateOrganization::route('/create'),
            'edit' => EditOrganization::route('/{record}/edit'),
        ];
    }
}

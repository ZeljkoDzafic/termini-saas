<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements;

use App\Filament\Practice\Resources\ProviderEngagements\Pages\CreateProviderEngagement;
use App\Filament\Practice\Resources\ProviderEngagements\Pages\EditProviderEngagement;
use App\Filament\Practice\Resources\ProviderEngagements\Pages\ListProviderEngagements;
use App\Filament\Practice\Resources\ProviderEngagements\Schemas\ProviderEngagementForm;
use App\Filament\Practice\Resources\ProviderEngagements\Tables\ProviderEngagementsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderEngagement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T102 — Filament "Practice" panel resurs za angazman stomatologa (App\Models\Provider,
 * globalni identitet) u trenutnoj ordinaciji (App\Models\ProviderEngagement, tenant-owned).
 * Tenant-scoping dolazi iz ProviderEngagement::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\ProviderEngagementPolicy + RLS, isti obrazac kao Locations\LocationResource. Nema
 * domenskog servisa nad ProviderEngagement (za razliku od EmergencyDutyShift/DutyShiftService) pa
 * Create/Edit stranice idu preko regularnog Eloquent create/update.
 */
class ProviderEngagementResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.angazmani');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.angazman');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.angazmani_240');
    }

    protected static ?string $model = ProviderEngagement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return ProviderEngagementForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderEngagementsTable::configure($table);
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
            'index' => ListProviderEngagements::route('/'),
            'create' => CreateProviderEngagement::route('/create'),
            'edit' => EditProviderEngagement::route('/{record}/edit'),
        ];
    }
}

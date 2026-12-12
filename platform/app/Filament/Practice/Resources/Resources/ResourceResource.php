<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Resources;

use App\Enums\ResourceType;
use App\Filament\Practice\Resources\Resources\Pages\CreateResource;
use App\Filament\Practice\Resources\Resources\Pages\EditResource;
use App\Filament\Practice\Resources\Resources\Pages\ListResources;
use App\Filament\Practice\Resources\Resources\Schemas\ResourceForm;
use App\Filament\Practice\Resources\Resources\Tables\ResourcesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Resource as ResourceModel;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * tasks.md T101 — stolice/sobe/oprema (db/schema.sql sekcija 04). Tenant-scoping dolazi iz
 * Resource::BelongsToTenant (Eloquent global scope, ergonomija) — stvarna odbrana je
 * App\Policies\ResourcePolicy + RLS, ovaj resurs ih ne zaobilazi (nema withoutTenantScope).
 */
class ResourceResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_resurs');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_resursi');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.resursi');
    }

    protected static ?string $model = ResourceModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return ResourceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ResourcesTable::configure($table);
    }

    /**
     * Stolovi (resource_type = table) se vode u "Stolovi" (spec 006), ne ovdje.
     *
     * @return Builder<ResourceModel>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<ResourceModel> $query */
        $query = parent::getEloquentQuery()->where('resource_type', '!=', ResourceType::Table->value);

        return $query;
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
            'index' => ListResources::route('/'),
            'create' => CreateResource::route('/create'),
            'edit' => EditResource::route('/{record}/edit'),
        ];
    }
}

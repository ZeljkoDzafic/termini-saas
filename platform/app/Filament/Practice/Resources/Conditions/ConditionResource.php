<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions;

use App\Filament\Practice\Resources\Conditions\Pages\CreateCondition;
use App\Filament\Practice\Resources\Conditions\Pages\EditCondition;
use App\Filament\Practice\Resources\Conditions\Pages\ListConditions;
use App\Filament\Practice\Resources\Conditions\Schemas\ConditionForm;
use App\Filament\Practice\Resources\Conditions\Tables\ConditionsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Condition;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T203 — Filament "Practice" panel CRUD za dijagnoze pacijenta (App\Models\Condition).
 * Isti obrazac kao MedicationResource (conditions IMA `record_status`/`supersedes_id`, Ustav §4
 * vrijedi, sign/correct radni tok je namjerno van dosega ovog resursa — vidi Pages\EditCondition).
 * Tenant-scoping dolazi iz Condition::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\ConditionPolicy + RLS.
 */
class ConditionResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_dijagnoza');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_dijagnoze');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.dijagnoze');
    }

    protected static ?string $model = Condition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return ConditionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ConditionsTable::configure($table);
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
            'index' => ListConditions::route('/'),
            'create' => CreateCondition::route('/create'),
            'edit' => EditCondition::route('/{record}/edit'),
        ];
    }
}

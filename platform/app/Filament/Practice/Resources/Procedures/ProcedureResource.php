<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures;

use App\Filament\Practice\Resources\Procedures\Pages\CreateProcedure;
use App\Filament\Practice\Resources\Procedures\Pages\EditProcedure;
use App\Filament\Practice\Resources\Procedures\Pages\ListProcedures;
use App\Filament\Practice\Resources\Procedures\Pages\ViewProcedure;
use App\Filament\Practice\Resources\Procedures\Schemas\ProcedureForm;
use App\Filament\Practice\Resources\Procedures\Schemas\ProcedureInfolist;
use App\Filament\Practice\Resources\Procedures\Tables\ProceduresTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Procedure;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T206 — Filament "Practice" panel resurs za proceduru (App\Models\Procedure,
 * db/schema.sql sekcija 05). Tenant-scoping dolazi automatski iz Procedure::BelongsToTenant
 * global scope (isti obrazac kao TreatmentPlanResource — nema potrebe za explicit
 * getEloquentQuery() override), a stvarna odbrana je App\Policies\ProcedurePolicy + RLS.
 *
 * `form()` je fallback/edit-podrazumijevana sema (Schemas\ProcedureForm::configureEdit) —
 * Create stranica override-uje `form()` svojom semom (tri oblika reference: zub/plan/nijedno,
 * spec.md US-04) jer kreiranje ide ISKLJUČIVO kroz
 * App\Domain\Clinical\TreatmentPlan\ProcedureService::create()/createForScope().
 */
class ProcedureResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_procedura');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_procedure');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.procedure');
    }

    protected static ?string $model = Procedure::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return ProcedureForm::configureEdit($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProcedureInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProceduresTable::configure($table);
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
            'index' => ListProcedures::route('/'),
            'create' => CreateProcedure::route('/create'),
            'view' => ViewProcedure::route('/{record}'),
            'edit' => EditProcedure::route('/{record}/edit'),
        ];
    }
}

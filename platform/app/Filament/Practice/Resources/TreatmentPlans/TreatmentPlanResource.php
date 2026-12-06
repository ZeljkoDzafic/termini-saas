<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans;

use App\Filament\Practice\Resources\TreatmentPlans\Pages\CreateTreatmentPlan;
use App\Filament\Practice\Resources\TreatmentPlans\Pages\EditTreatmentPlan;
use App\Filament\Practice\Resources\TreatmentPlans\Pages\ListTreatmentPlans;
use App\Filament\Practice\Resources\TreatmentPlans\Pages\ViewTreatmentPlan;
use App\Filament\Practice\Resources\TreatmentPlans\Schemas\TreatmentPlanForm;
use App\Filament\Practice\Resources\TreatmentPlans\Schemas\TreatmentPlanInfolist;
use App\Filament\Practice\Resources\TreatmentPlans\Tables\TreatmentPlansTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\TreatmentPlan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T206 — Filament "Practice" panel resurs za plan terapije
 * (App\Models\TreatmentPlan, db/schema.sql sekcija 05). Tenant-scoping dolazi automatski iz
 * TreatmentPlan::BelongsToTenant global scope (isti obrazac kao LocationClosureResource/
 * OrganizationPatientRecordResource — nema potrebe za explicit getEloquentQuery() override), a
 * stvarna odbrana je App\Policies\TreatmentPlanPolicy + RLS.
 *
 * `form()` je fallback/edit-podrazumijevana sema (Schemas\TreatmentPlanForm::configureEdit) —
 * Create stranica override-uje `form()` svojom semom jer kreiranje ide ISKLJUČIVO kroz
 * App\Domain\Clinical\TreatmentPlan\TreatmentPlanService::propose(), nikad kroz direktan
 * `TreatmentPlan::create()` (isti obrazac kao Pages\CreateOrganizationPatientRecord).
 */
class TreatmentPlanResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.planovi_terapije');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.plan_terapije_319');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.planovi_terapije_320');
    }

    protected static ?string $model = TreatmentPlan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return TreatmentPlanForm::configureEdit($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TreatmentPlanInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TreatmentPlansTable::configure($table);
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
            'index' => ListTreatmentPlans::route('/'),
            'create' => CreateTreatmentPlan::route('/create'),
            'view' => ViewTreatmentPlan::route('/{record}'),
            'edit' => EditTreatmentPlan::route('/{record}/edit'),
        ];
    }
}

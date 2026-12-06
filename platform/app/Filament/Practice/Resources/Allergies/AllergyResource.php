<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Allergies;

use App\Filament\Practice\Resources\Allergies\Pages\CreateAllergy;
use App\Filament\Practice\Resources\Allergies\Pages\EditAllergy;
use App\Filament\Practice\Resources\Allergies\Pages\ListAllergies;
use App\Filament\Practice\Resources\Allergies\Schemas\AllergyForm;
use App\Filament\Practice\Resources\Allergies\Tables\AllergiesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Allergy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T203 — Filament "Practice" panel CRUD za alergije pacijenta (App\Models\Allergy).
 * Prost klinički zapis bez record_status/supersedes_id (schema.sql sekcija 05, vidi komentar na
 * Allergy modelu) — nema sign/correct radni tok kao Encounter/ClinicalNote, samo evidencija.
 * Tenant-scoping dolazi iz Allergy::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\AllergyPolicy + RLS, isti obrazac kao LocationOpeningHourResource.
 */
class AllergyResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_alergija');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_alergije');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.alergije');
    }

    protected static ?string $model = Allergy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return AllergyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AllergiesTable::configure($table);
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
            'index' => ListAllergies::route('/'),
            'create' => CreateAllergy::route('/create'),
            'edit' => EditAllergy::route('/{record}/edit'),
        ];
    }
}

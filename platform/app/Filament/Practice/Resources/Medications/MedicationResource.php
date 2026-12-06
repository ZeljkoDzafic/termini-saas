<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Medications;

use App\Filament\Practice\Resources\Medications\Pages\CreateMedication;
use App\Filament\Practice\Resources\Medications\Pages\EditMedication;
use App\Filament\Practice\Resources\Medications\Pages\ListMedications;
use App\Filament\Practice\Resources\Medications\Schemas\MedicationForm;
use App\Filament\Practice\Resources\Medications\Tables\MedicationsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Medication;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T203 — Filament "Practice" panel CRUD za lijekove pacijenta (App\Models\Medication).
 * Za razliku od Allergy, medications IMA `record_status`/`supersedes_id` (schema.sql sekcija 05) —
 * Ustav §4 vrijedi ("potpisan klinički zapis se ne mijenja"). Ovaj resurs namjerno NE gradi
 * sign/correct radni tok (to je poseban zadatak) — novi zapis je uvijek 'draft'
 * (App\Domain\Clinical\Record\MedicationService::record()), a Pages\EditMedication odbija izmjenu
 * čim zapis prestane biti 'draft' (vidi taj fajl). Tenant-scoping dolazi iz
 * Medication::BelongsToTenant (ergonomija) — stvarna odbrana je App\Policies\MedicationPolicy + RLS.
 */
class MedicationResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_lijek');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_lijekovi');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.lijekovi');
    }

    protected static ?string $model = Medication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return MedicationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MedicationsTable::configure($table);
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
            'index' => ListMedications::route('/'),
            'create' => CreateMedication::route('/create'),
            'edit' => EditMedication::route('/{record}/edit'),
        ];
    }
}

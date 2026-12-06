<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords;

use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\CreateOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\EditOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ListOrganizationPatientRecords;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOdontogram;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordInfolist;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Tables\OrganizationPatientRecordsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\OrganizationPatientRecord;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * T201 — Filament "Practice" panel resurs za lokalni karton pacijenta
 * (App\Models\OrganizationPatientRecord, db/schema.sql sekcija 05). Tenant-scoping dolazi
 * automatski iz OrganizationPatientRecord::BelongsToTenant global scope (isti obrazac kao
 * LocationClosureResource — nema potrebe za explicit getEloquentQuery() override, scope vec
 * filtrira po TenantContext) — ovo je ergonomija, stvarna odbrana je
 * App\Policies\OrganizationPatientRecordPolicy + RLS (migracija 0001_01_01_000013).
 *
 * `form()` ovdje je fallback/edit-podrazumijevana sema (Schemas\OrganizationPatientRecordForm
 * ::configureEdit) — Create i Edit stranice namjerno override-uju `form()` svaka sa svojom
 * semom (vidi Pages\CreateOrganizationPatientRecord/Pages\EditOrganizationPatientRecord) jer
 * kreiranje ide preko virtuelnih ličnih polja + PatientRegistrar, ne kroz direktan model create.
 *
 * `getPages()` uključuje 'view-odontogram' (T205) — Pages\ViewOdontogram je samostalna stranica
 * (ne ViewRecord potklasa) jer prikazuje računatu OdontogramSnapshot projekciju, ne polja ovog
 * modela; sopstvenu autorizaciju radi preko OrganizationPatientRecordResource::canView().
 */
class OrganizationPatientRecordResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.kartoni_pacijenata');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.karton_pacijenta_143');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.kartoni_pacijenata_144');
    }

    protected static ?string $model = OrganizationPatientRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return OrganizationPatientRecordForm::configureEdit($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrganizationPatientRecordInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrganizationPatientRecordsTable::configure($table);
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
            'index' => ListOrganizationPatientRecords::route('/'),
            'create' => CreateOrganizationPatientRecord::route('/create'),
            'view' => ViewOrganizationPatientRecord::route('/{record}'),
            'edit' => EditOrganizationPatientRecord::route('/{record}/edit'),
            'view-odontogram' => ViewOdontogram::route('/{record}/odontogram'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters;

use App\Filament\Practice\Resources\Encounters\Pages\CreateEncounter;
use App\Filament\Practice\Resources\Encounters\Pages\EditEncounter;
use App\Filament\Practice\Resources\Encounters\Pages\ListEncounters;
use App\Filament\Practice\Resources\Encounters\Pages\ViewEncounter;
use App\Filament\Practice\Resources\Encounters\Schemas\EncounterForm;
use App\Filament\Practice\Resources\Encounters\Tables\EncountersTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Encounter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T204 — Filament "Practice" panel resurs za klinicki susret
 * (App\Domain\Clinical\Record\EncounterService). Tenant-scoping dolazi iz
 * Encounter::BelongsToTenant (ergonomija) — stvarna odbrana je App\Policies\EncounterPolicy + RLS,
 * isti obrazac kao LocationClosureResource/EmergencyDutyShiftResource.
 *
 * Ustav §4: potpisan (ili korigovan) susret se vise ne moze mijenjati. EncounterPolicy::update()
 * vec vraca false za status Signed/Corrected PRIJE bilo koje druge provjere — Filament-ov
 * "EditAction" u tabeli i EditRecord::mount() automatski koriste tu istu provjeru
 * (getEditAuthorizationResponse -> Gate -> EncounterPolicy::update()), pa se signed/corrected
 * susret NE MOZE otvoriti na /edit (403) niti dugme "Uredi" ostaje vidljivo u tabeli — provjereno
 * u PracticeEncounterResourceTest, nema dodatne bypass logike ovdje.
 *
 * Ovaj resurs NAMJERNO ne gradi "Potpisi"/"Zatvori" radni tok za Encounter (EncounterService::
 * close()/sign() nisu izlozeni kroz UI u ovom tasku) — sam Encounter ostaje 'draft' dok se taj
 * poseban zadatak ne doda; imutabilnost gore vazi cim status ipak postane signed/corrected (npr.
 * kroz servisni sloj direktno, kao u testovima).
 */
class EncounterResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_pregled');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_pregledi');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.pregledi');
    }

    protected static ?string $model = Encounter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return EncounterForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EncountersTable::configure($table);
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
            'index' => ListEncounters::route('/'),
            'create' => CreateEncounter::route('/create'),
            'view' => ViewEncounter::route('/{record}'),
            'edit' => EditEncounter::route('/{record}/edit'),
        ];
    }
}

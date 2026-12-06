<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes;

use App\Filament\Practice\Resources\ClinicalNotes\Pages\CreateClinicalNote;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\EditClinicalNote;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\ListClinicalNotes;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\ViewClinicalNote;
use App\Filament\Practice\Resources\ClinicalNotes\Schemas\ClinicalNoteForm;
use App\Filament\Practice\Resources\ClinicalNotes\Tables\ClinicalNotesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ClinicalNote;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T204 — Filament "Practice" panel resurs za versionisanu kliničku bilješku
 * (App\Domain\Clinical\Record\ClinicalNoteService). Tenant-scoping dolazi iz
 * ClinicalNote::BelongsToTenant (ergonomija) — stvarna odbrana je App\Policies\ClinicalNotePolicy
 * + RLS, isti obrazac kao LocationClosureResource/EmergencyDutyShiftResource.
 *
 * Ustav §4 ("potpisana bilješka se ne mijenja"): ClinicalNotePolicy::update() vec vraca false za
 * status Signed/Corrected PRIJE bilo koje druge provjere, i ClinicalNotePolicy::delete() UVIJEK
 * vraca false (nema brisanja kliničkog zapisa). Filament-ov "EditAction"/"DeleteAction" bi
 * automatski postovao te iste provjere preko istog Gate mehanizma kao EncounterResource — ovaj
 * resurs namjerno uopste NE dodaje DeleteAction (brisanje kliničkog zapisa je konceptualno
 * iskljuceno, ne samo policy-blokirano).
 *
 * JEDINI nacin da se sadrzaj POTPISANE bilješke promijeni je Tables\ClinicalNotesTable "Ispravi"
 * akcija, koja zove ClinicalNoteService::correct() i pravi NOVI red sa supersedes_id — nikad
 * regularna Edit stranica (ta ostaje dostupna SAMO dok je bilješka 'draft', blokirana policy-jem
 * cim postane signed/corrected, isto kao Encounters).
 */
class ClinicalNoteResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.klinicki_zapisi');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.klinicki_zapis');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.klinicki_zapisi_14');
    }

    protected static ?string $model = ClinicalNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return ClinicalNoteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClinicalNotesTable::configure($table);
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
            'index' => ListClinicalNotes::route('/'),
            'create' => CreateClinicalNote::route('/create'),
            'view' => ViewClinicalNote::route('/{record}'),
            'edit' => EditClinicalNote::route('/{record}/edit'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts;

use App\Filament\Practice\Resources\EmergencyDutyShifts\Pages\CreateEmergencyDutyShift;
use App\Filament\Practice\Resources\EmergencyDutyShifts\Pages\EditEmergencyDutyShift;
use App\Filament\Practice\Resources\EmergencyDutyShifts\Pages\ListEmergencyDutyShifts;
use App\Filament\Practice\Resources\EmergencyDutyShifts\Schemas\EmergencyDutyShiftForm;
use App\Filament\Practice\Resources\EmergencyDutyShifts\Tables\EmergencyDutyShiftsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\EmergencyDutyShift;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T901 — Filament "Practice" panel resurs za dežurne smjene
 * (App\Domain\Emergency\DutyShiftService). Tenant-scoping dolazi iz
 * EmergencyDutyShift::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\EmergencyDutyShiftPolicy + RLS. Kreiranje i publish/unpublish NIKAD ne idu direktno
 * na Eloquent — uvijek kroz DutyShiftService da se ne zaobiđe exclusion-constraint-safe logika
 * (vidi Pages\CreateEmergencyDutyShift i Tables\EmergencyDutyShiftsTable).
 */
class EmergencyDutyShiftResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.dezurstva');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.dezurstvo');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.dezurstva_52');
    }

    protected static ?string $model = EmergencyDutyShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return EmergencyDutyShiftForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EmergencyDutyShiftsTable::configure($table);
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
            'index' => ListEmergencyDutyShifts::route('/'),
            'create' => CreateEmergencyDutyShift::route('/create'),
            'edit' => EditEmergencyDutyShift::route('/{record}/edit'),
        ];
    }
}

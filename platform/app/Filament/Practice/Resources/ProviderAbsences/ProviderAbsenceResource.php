<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences;

use App\Filament\Practice\Resources\ProviderAbsences\Pages\CreateProviderAbsence;
use App\Filament\Practice\Resources\ProviderAbsences\Pages\EditProviderAbsence;
use App\Filament\Practice\Resources\ProviderAbsences\Pages\ListProviderAbsences;
use App\Filament\Practice\Resources\ProviderAbsences\Schemas\ProviderAbsenceForm;
use App\Filament\Practice\Resources\ProviderAbsences\Tables\ProviderAbsencesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderAbsence;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T1005 — Filament "Practice" panel CRUD za odsustva stomatologa
 * (App\Domain\Availability\AbsenceService). Tenant-scoping dolazi iz
 * ProviderAbsence::BelongsToTenant (ergonomija) — stvarna odbrana je App\Policies\
 * ProviderAbsencePolicy + RLS, isti obrazac kao Locations\LocationResource. Kreiranje NIKAD ne ide
 * direktno na Eloquent — uvijek kroz AbsenceService::createWithinEngagement() da se ne zaobiđe
 * skraćivanje odsustva na kraj angažmana (vidi Pages\CreateProviderAbsence i klasni komentar
 * AbsenceService).
 */
class ProviderAbsenceResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_odsustvo');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_odsustva');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.odsustva');
    }

    protected static ?string $model = ProviderAbsence::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserMinus;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return ProviderAbsenceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderAbsencesTable::configure($table);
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
            'index' => ListProviderAbsences::route('/'),
            'create' => CreateProviderAbsence::route('/create'),
            'edit' => EditProviderAbsence::route('/{record}/edit'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationLanguages;

use App\Filament\Practice\Resources\LocationLanguages\Pages\CreateLocationLanguage;
use App\Filament\Practice\Resources\LocationLanguages\Pages\EditLocationLanguage;
use App\Filament\Practice\Resources\LocationLanguages\Pages\ListLocationLanguages;
use App\Filament\Practice\Resources\LocationLanguages\Schemas\LocationLanguageForm;
use App\Filament\Practice\Resources\LocationLanguages\Tables\LocationLanguagesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\LocationLanguage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * tasks.md T1101 — koje jezike lokacija stvarno pruza (agregat osoblja, ne UI locale, vidi
 * App\Models\LocationLanguage i App\Domain\Directory\Languages\SpokenLanguageService). Ovi redovi
 * hrane App\Domain\Directory\Languages\LanguageFilter i javnu pretragu direktorijuma
 * (PracticeSearchService) preko `language_codes` filtera — vidi tests/Feature/Directory/LanguageTest.
 *
 * Tenant-scoping dolazi iz LocationLanguage::BelongsToTenant (Eloquent global scope, ergonomija)
 * — stvarna odbrana je App\Policies\LocationLanguagePolicy + RLS, ovaj resurs ih ne zaobilazi
 * (nema withoutTenantScope).
 */
class LocationLanguageResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.jezici_lokacije');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.jezik_lokacije');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.jezici_lokacije_97');
    }

    protected static ?string $model = LocationLanguage::class;

    protected static ?string $recordTitleAttribute = 'language_code';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return LocationLanguageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationLanguagesTable::configure($table);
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
            'index' => ListLocationLanguages::route('/'),
            'create' => CreateLocationLanguage::route('/create'),
            'edit' => EditLocationLanguage::route('/{record}/edit'),
        ];
    }
}

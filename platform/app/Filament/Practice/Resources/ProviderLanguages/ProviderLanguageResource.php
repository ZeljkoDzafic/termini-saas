<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages;

use App\Filament\Practice\Resources\ProviderLanguages\Pages\CreateProviderLanguage;
use App\Filament\Practice\Resources\ProviderLanguages\Pages\EditProviderLanguage;
use App\Filament\Practice\Resources\ProviderLanguages\Pages\ListProviderLanguages;
use App\Filament\Practice\Resources\ProviderLanguages\Schemas\ProviderLanguageForm;
use App\Filament\Practice\Resources\ProviderLanguages\Tables\ProviderLanguagesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderLanguage;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * tasks.md T1101 (drugi dio, provider strana, dovršeno 2026-07-30 — `location_languages` strana
 * je već pokrivena od ranije) — koje jezike govori KONKRETAN stomatolog i sa kojim nivoom znanja
 * (App\Models\ProviderLanguage, App\Domain\Directory\Languages\SpokenLanguageService). Ovi redovi
 * hrane App\Domain\Directory\Search\PublicProfileService::presentProviders() (javni profil
 * stomatologa) — vidi tests/Feature/Directory/LanguageTest i
 * tests/Feature/Filament/PracticeProviderLanguageResourceTest.
 *
 * `provider_languages` NEMA organization_id — Provider je globalni identitet (data-model.md "Tri
 * nivoa identiteta"), pa ova tabela NIJE tenant-owned i NE koristi BelongsToTenant (za razliku od
 * LocationLanguageResource, čiji je Location tenant-scoped). Tenant izolacija ovdje mora ići
 * EKSPLICITNO kroz JOIN na `provider_engagements` (koji JESTE tenant-owned): ova stranica
 * prikazuje i dozvoljava upravljanje samo jezicima stomatologa koji imaju AKTIVAN angažman u
 * trenutnoj organizaciji — isti `whereHas('provider.engagements', ...)` obrazac kao
 * App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource::getEloquentQuery() (koji
 * rješava identičan problem za App\Models\ProviderProfile), i ista provjera na nivou pojedinačnog
 * zapisa u App\Policies\ProviderLanguagePolicy.
 */
class ProviderLanguageResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.jezici_osoblja');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.jezik_osoblja');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.jezici_osoblja_257');
    }

    protected static ?string $model = ProviderLanguage::class;

    protected static ?string $recordTitleAttribute = 'language_code';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return ProviderLanguageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderLanguagesTable::configure($table);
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
            'index' => ListProviderLanguages::route('/'),
            'create' => CreateProviderLanguage::route('/create'),
            'edit' => EditProviderLanguage::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $today = CarbonImmutable::now()->toDateString();

        return parent::getEloquentQuery()
            ->whereHas('provider.engagements', function (Builder $query) use ($today): void {
                $query->where('starts_on', '<=', $today)
                    ->where(function (Builder $inner) use ($today): void {
                        $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
                    });
            });
    }
}

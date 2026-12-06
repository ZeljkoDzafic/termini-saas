<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation;

use App\Filament\Practice\Resources\ProviderEducation\Pages\CreateProviderEducation;
use App\Filament\Practice\Resources\ProviderEducation\Pages\EditProviderEducation;
use App\Filament\Practice\Resources\ProviderEducation\Pages\ListProviderEducation;
use App\Filament\Practice\Resources\ProviderEducation\Schemas\ProviderEducationForm;
use App\Filament\Practice\Resources\ProviderEducation\Tables\ProviderEducationTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderEducation;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * tasks.md T108 — formalno obrazovanje stomatologa (App\Models\ProviderEducation,
 * DENTIST-PROFILES.md "Obrazovanje i stručni razvoj"). Certifikati/članstva su ODVOJENA
 * kolekcija (ProviderCredentialResource) sa drugačijim pravilom javne vidljivosti.
 *
 * `provider_education` NEMA organization_id — Provider je globalni identitet (data-model.md "Tri
 * nivoa identiteta"), pa ova tabela NIJE tenant-owned i NE koristi BelongsToTenant. Tenant
 * izolacija ovdje mora ići EKSPLICITNO kroz JOIN na `provider_engagements` (koji JESTE
 * tenant-owned): ova stranica prikazuje i dozvoljava upravljanje samo obrazovanjem stomatologa
 * koji imaju AKTIVAN angažman u trenutnoj organizaciji — isti `whereHas('provider.engagements',
 * ...)` obrazac kao ProviderLanguageResource::getEloquentQuery() i
 * ProviderProfileResource::getEloquentQuery(), i ista provjera na nivou pojedinačnog zapisa u
 * App\Policies\ProviderEducationPolicy.
 */
class ProviderEducationResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.obrazovanje');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.stavka_obrazovanja');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.stavke_obrazovanja');
    }

    protected static ?string $model = ProviderEducation::class;

    protected static ?string $recordTitleAttribute = 'qualification';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return ProviderEducationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderEducationTable::configure($table);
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
            'index' => ListProviderEducation::route('/'),
            'create' => CreateProviderEducation::route('/create'),
            'edit' => EditProviderEducation::route('/{record}/edit'),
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

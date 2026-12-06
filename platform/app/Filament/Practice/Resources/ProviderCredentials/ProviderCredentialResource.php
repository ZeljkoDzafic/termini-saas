<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials;

use App\Filament\Practice\Resources\ProviderCredentials\Pages\CreateProviderCredential;
use App\Filament\Practice\Resources\ProviderCredentials\Pages\EditProviderCredential;
use App\Filament\Practice\Resources\ProviderCredentials\Pages\ListProviderCredentials;
use App\Filament\Practice\Resources\ProviderCredentials\Schemas\ProviderCredentialForm;
use App\Filament\Practice\Resources\ProviderCredentials\Tables\ProviderCredentialsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderCredential;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * tasks.md T108 — certifikati, članstva, kursevi, publikacije i nagrade stomatologa
 * (App\Models\ProviderCredential, App\Enums\CredentialType, DENTIST-PROFILES.md "Obrazovanje i
 * stručni razvoj"). Javno se prikazuje SAMO kad je `public = true` I `verification_status =
 * verified` — to pravilo živi u App\Domain\Identity\CredentialVisibility, ne ovdje: ovaj resurs
 * je interni Practice UI za unos/održavanje, ne javni prikaz.
 *
 * `provider_credentials` NEMA organization_id — Provider je globalni identitet (data-model.md
 * "Tri nivoa identiteta"), pa ova tabela NIJE tenant-owned i NE koristi BelongsToTenant. Tenant
 * izolacija ovdje mora ići EKSPLICITNO kroz JOIN na `provider_engagements` (koji JESTE
 * tenant-owned): ova stranica prikazuje i dozvoljava upravljanje samo credential-ima stomatologa
 * koji imaju AKTIVAN angažman u trenutnoj organizaciji — isti `whereHas('provider.engagements',
 * ...)` obrazac kao ProviderLanguageResource::getEloquentQuery() i
 * ProviderEducationResource::getEloquentQuery(), i ista provjera na nivou pojedinačnog zapisa u
 * App\Policies\ProviderCredentialPolicy.
 */
class ProviderCredentialResource extends Resource
{
    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_kvalifikacija');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.m_kvalifikacije');
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.kvalifikacije');
    }

    protected static ?string $model = ProviderCredential::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return ProviderCredentialForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderCredentialsTable::configure($table);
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
            'index' => ListProviderCredentials::route('/'),
            'create' => CreateProviderCredential::route('/create'),
            'edit' => EditProviderCredential::route('/{record}/edit'),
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

<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\ProviderLicenses;

use App\Filament\Platform\Resources\ProviderLicenses\Pages\ListProviderLicenses;
use App\Filament\Platform\Resources\ProviderLicenses\Tables\ProviderLicensesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderLicense;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * tasks.md T107 — verifikacija licenci pružalaca je platformska administracija (tasks.md T005
 * "organizacije, licence, moderacija" u Platform panelu), ne Practice panel: licenca ne smije
 * biti samo-potvrđena od strane ordinacije koja angažuje tog stomatologa. ProviderLicense NIJE
 * tenant-owned (globalni platformski entitet vezan za Provider, vidi App\Policies\
 * ProviderLicensePolicy), pa se ovdje NE koristi Gate::policy default resolution za standardne
 * CRUD sposobnosti (viewAny/create/update/delete) — App\Policies\ProviderLicensePolicy je
 * namjerno TENANT-SCOPED (owner/admin ordinacije koja angažuje pružaoca, preko AccessEvaluator/
 * care_relationship formule) i bez tenant konteksta (kakav Platform panel ima) uvijek vraća
 * false; a Filament-ov fallback za ability koja ne postoji na policy klasi (npr. viewAny) je
 * DOZVOLI, ne odbij (vidi Filament\get_authorization_response) — oslanjanje na default resolution
 * bi ili blokiralo platform admina (kad bi postojao Gate::policy za sve abilities) ili pogrešno
 * dozvolilo svakom prijavljenom korisniku (za abilities koje policy ne definiše). Zato su
 * can*() metode ovdje eksplicitno vezane za istu provjeru koju panel već primjenjuje
 * (User::canAccessPanel 'platform' => is_platform_admin) — bez diranja postojeće policy klase.
 */
class ProviderLicenseResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.licence_za_rad');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_licenca_za_rad');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_licence_za_rad');
    }

    protected static ?string $model = ProviderLicense::class;

    protected static ?string $recordTitleAttribute = 'regulator_name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    public static function table(Table $table): Table
    {
        return ProviderLicensesTable::configure($table);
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
            'index' => ListProviderLicenses::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return self::isPlatformAdmin();
    }

    public static function canView(Model $record): bool
    {
        return self::isPlatformAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    private static function isPlatformAdmin(): bool
    {
        return (bool) (Auth::user()?->is_platform_admin);
    }
}

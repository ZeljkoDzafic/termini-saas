<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Presets;

use App\Domain\Presets\PresetLang;
use App\Filament\Platform\Resources\Presets\Pages\ListPresets;
use App\Filament\Platform\Resources\Presets\Tables\PresetsTable;
use App\Models\PresetFlag;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Platformski pregled presetova djelatnosti i prekidač po presetu (spec 005). `preset_flags` nije
 * tenant tabela: isključen preset se ne nudi novim biznisima ni u samoprijavi, a već primijenjene
 * stavke ostaju netaknute. Samo platform admin; bez kreiranja i brisanja (redovi se sinhronizuju sa
 * config/presets pri otvaranju liste). Pristup je vezan za `is_platform_admin` kao i ostali platformski
 * resursi (vidi ProviderLicenseResource).
 */
class PresetResource extends Resource
{
    protected static ?string $model = PresetFlag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $recordTitleAttribute = 'preset_key';

    public static function getNavigationLabel(): string
    {
        return PresetLang::t('ui.platform_nav');
    }

    public static function getModelLabel(): string
    {
        return PresetLang::t('ui.platform_name');
    }

    public static function getPluralModelLabel(): string
    {
        return PresetLang::t('ui.platform_nav');
    }

    public static function table(Table $table): Table
    {
        return PresetsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => ListPresets::route('/')];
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

    public static function isPlatformAdmin(): bool
    {
        return (bool) (Auth::user()?->is_platform_admin);
    }
}

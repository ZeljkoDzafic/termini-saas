<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles;

use App\Filament\Practice\Resources\ProviderProfiles\Pages\CreateProviderProfile;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\EditProviderProfile;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\ListProviderProfiles;
use App\Filament\Practice\Resources\ProviderProfiles\Pages\ViewProviderProfile;
use App\Filament\Practice\Resources\ProviderProfiles\Schemas\ProviderProfileForm;
use App\Filament\Practice\Resources\ProviderProfiles\Schemas\ProviderProfilePublicPreview;
use App\Filament\Practice\Resources\ProviderProfiles\Tables\ProviderProfilesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ProviderProfile;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * tasks.md T106 — Filament "Practice" panel resurs za globalni profesionalni profil stomatologa
 * (App\Models\ProviderProfile: biografija, jezici, stručna interesovanja — db/schema.sql sekcija
 * 02). ProviderProfile NIJE tenant-owned (nema organization_id, dijeli ga svaka ordinacija koja
 * angažuje tog stomatologa), pa BelongsToTenant ovdje ne postoji i ne primjenjuje se.
 *
 * Vidljivost je umjesto toga ograničena preko `getEloquentQuery()`: samo profili stomatologa koji
 * imaju AKTIVAN App\Models\ProviderEngagement u trenutnoj organizaciji (period starts_on/ends_on
 * obuhvata danas) su vidljivi/uredivi iz ovog panela — isto pravilo koje App\Policies
 * \ProviderProfilePolicy provjerava za pojedinačan zapis. `provider.engagements` relacija ovdje
 * automatski nasljeđuje ProviderEngagement::BelongsToTenant global scope (isti obrazac kao
 * whereHas nad bilo kojim tenant-owned modelom), pa organization_id nije potrebno ručno navoditi.
 *
 * `portrait_document_id` (fotografija) je NAMJERNO IZOSTAVLJENO sa forme — App\Models\Document
 * zahtijeva NOT NULL `patient_identity_id` (migracija 0001_01_01_000010) i document_links CHECK
 * ne poznaje 'provider_profile' kao linked_type, pa trenutna Documents šema ne podržava upload
 * fotografije stomatologa; to je poseban zadatak (proširenje Documents domena), ne ovaj task.
 */
class ProviderProfileResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.profesionalni_profili');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.profesionalni_profil');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.profesionalni_profili_266');
    }

    protected static ?string $model = ProviderProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return ProviderProfileForm::configure($schema);
    }

    // T109 — "Javni pregled": ViewRecord stranica renderuje TAČNO javni odgovor kroz isti
    // App\Domain\Identity\PublicProviderProfileSerializer koji koristi javni direktorijum.
    public static function infolist(Schema $schema): Schema
    {
        return ProviderProfilePublicPreview::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderProfilesTable::configure($table);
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

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProviderProfiles::route('/'),
            'create' => CreateProviderProfile::route('/create'),
            'view' => ViewProviderProfile::route('/{record}'),
            'edit' => EditProviderProfile::route('/{record}/edit'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T106. `provider_id` je primarni ključ (ProviderProfile nema HasUuids, vidi model
 * klasni komentar) — na kreiranju bira se od stomatologa sa AKTIVNIM angažmanom u trenutnoj
 * organizaciji koji JOŠ NEMA profil (isti uslov kao ProviderProfileResource::getEloquentQuery,
 * plus whereDoesntHave('profile') da se izbjegne pokušaj drugog zapisa sa istim ključem); na
 * izmjeni je onemogućen (disabled) jer se primarni ključ ne mijenja.
 *
 * `short_bio`/`full_bio` su jsonb kolone ključane po jeziku (bs, sr, hr, sl, mk, en — AGENTS.md
 * "Jezik") — KeyValue komponenta (isti obrazac kao LocationForm 'address'), ključ = kod jezika.
 * `verified_identity` je namjerno READ-ONLY (disabled Toggle): verifikacija identiteta je
 * platformska administracija (vidi App\Policies\ProviderLicensePolicy klasni komentar o
 * provider.verify dozvoli), ne nešto što owner_admin ordinacije sam sebi postavlja.
 */
class ProviderProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.stomatolog'))
                    ->schema([
                        Select::make('provider_id')
                            ->label(PracticeLang::t('practice.ui.stomatolog'))
                            ->options(fn (): array => Provider::query()
                                ->whereHas('engagements', function (Builder $query): void {
                                    $today = CarbonImmutable::now()->toDateString();

                                    $query->where('starts_on', '<=', $today)
                                        ->where(function (Builder $inner) use ($today): void {
                                            $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
                                        });
                                })
                                ->whereDoesntHave('profile')
                                ->orderBy('display_name')
                                ->pluck('display_name', 'id')
                                ->all())
                            ->searchable()
                            ->required()
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                    ]),
                Section::make(PracticeLang::t('practice.ui.biografija'))
                    ->columns(2)
                    ->schema([
                        KeyValue::make('short_bio')
                            ->label(PracticeLang::t('practice.ui.kratka_biografija_po_jeziku'))
                            ->keyLabel('Jezik (bs, sr, hr, sl, mk, en)')
                            ->valueLabel('Tekst')
                            ->default([])
                            ->columnSpanFull(),
                        KeyValue::make('full_bio')
                            ->label(PracticeLang::t('practice.ui.puna_biografija_po_jeziku'))
                            ->keyLabel('Jezik (bs, sr, hr, sl, mk, en)')
                            ->valueLabel('Tekst')
                            ->default([])
                            ->columnSpanFull(),
                        TagsInput::make('languages')
                            ->label(PracticeLang::t('practice.ui.jezici_iso_639_1'))
                            ->default([]),
                        TagsInput::make('professional_interests')
                            ->label(PracticeLang::t('practice.ui.strucna_interesovanja'))
                            ->default([]),
                    ]),
                Section::make(PracticeLang::t('practice.ui.javni_prikaz'))
                    ->columns(2)
                    ->schema([
                        KeyValue::make('public_links')
                            ->label(PracticeLang::t('practice.ui.javni_linkovi'))
                            ->keyLabel('Naziv')
                            ->valueLabel('URL')
                            ->default([])
                            ->columnSpanFull(),
                        DateTimePicker::make('published_at')
                            ->label(PracticeLang::t('practice.ui.objavljen_od'))
                            ->native(false)
                            ->seconds(false)
                            ->helperText(PracticeLang::t('practice.ui.ostavite_prazno_da_profil_ne_bude_javno_objavlje')),
                        Toggle::make('verified_identity')
                            ->label(PracticeLang::t('practice.ui.identitet_verifikovan'))
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText(PracticeLang::t('practice.ui.postavlja_se_kroz_platformsku_verifikaciju_ne_ov')),
                    ]),
            ]);
    }
}

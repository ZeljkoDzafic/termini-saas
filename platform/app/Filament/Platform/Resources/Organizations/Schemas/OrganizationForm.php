<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Organizations\Schemas;

use App\Domain\Directory\Geo\CityLookup;
use App\Domain\Directory\Geo\SubdivisionCatalog;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * `subdivision_code` je dodan jer ga App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver
 * ČITA (u BiH je fiskalna jurisdikcija entitetska, ne državna), a dotad nije postojao NIJEDAN
 * način da se popuni kroz UI — fiskalizacija je za svaku BA organizaciju padala na
 * UnsupportedFiscalJurisdictionException. `country_code` je namjerno ostao `TextInput`: šifarnik
 * država je predlog (`datalist`), nikad ograničenje, jer platformski admin mora moći registrovati
 * ordinaciju u bilo kojoj državi (produktni zahtjev, migracija 0001_01_01_000016 grupa 5).
 */
class OrganizationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('platform.ordinacija'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('legal_name')
                            ->label(PracticeLang::t('platform.pravni_naziv'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('public_name')
                            ->label(PracticeLang::t('platform.javni_naziv'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('country_code')
                            ->label(PracticeLang::t('platform.sifra_drzave_iso_3166_1_alpha_2'))
                            ->required()
                            ->length(2)
                            ->live(onBlur: true)
                            // `<datalist>` predlaže kodove iz šifarnika ali po HTML specifikaciji
                            // NE ograničava unos — bilo koja država ostaje unosiva.
                            ->datalist(fn (): array => array_keys(app(CityLookup::class)->countryOptions())),
                        Select::make('subdivision_code')
                            ->label(PracticeLang::t('platform.entitet_regija_iso_3166_2'))
                            ->options(fn (callable $get, mixed $state): array => self::subdivisionOptions($get, $state))
                            ->visible(fn (callable $get, mixed $state): bool => self::subdivisionOptions($get, $state) !== [])
                            ->helperText(PracticeLang::t('platform.obavezno_za_bih_fiskalna_jurisdikcija_je_entitet')),
                        Select::make('status')
                            ->label(PracticeLang::t('platform.status'))
                            ->options([
                                'pending' => PracticeLang::t('platform.na_cekanju'),
                                'active' => PracticeLang::t('platform.aktivna'),
                                'suspended' => PracticeLang::t('platform.suspendovana'),
                            ])
                            ->default('pending')
                            ->required(),
                    ]),
            ]);
    }

    /**
     * Prazan niz = za tu državu poddjela nije modelovana, pa je polje skriveno (kolona je
     * nullable). Sačuvana vrijednost van šifarnika se zadržava da je snimanje tiho ne obriše.
     *
     * @return array<string, string>
     */
    private static function subdivisionOptions(callable $get, mixed $state): array
    {
        $country = $get('country_code');

        return SubdivisionCatalog::withStoredValue(
            SubdivisionCatalog::optionsFor(is_string($country) ? $country : null),
            $state,
        );
    }
}

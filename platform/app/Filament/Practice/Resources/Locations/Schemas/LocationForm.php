<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Locations\Schemas;

use App\Domain\Directory\Geo\CityLookup;
use App\Domain\Directory\Geo\SubdivisionCatalog;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Models\Organization;
use App\Support\Geo\Filament\GeoFields;
use App\Support\Tenancy\TenantContext;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T101. `organization_id` namjerno NIJE polje na formi — CreateLocation ga puni iz
 * TenantContext (vidi Pages\CreateLocation::mutateFormDataBeforeCreate), osoblje ordinacije
 * ne bira za koju organizaciju kreira lokaciju, uvijek je to njihova aktivna organizacija
 * (Ustav §3, isto obrazloženje kao BelongsToTenant).
 *
 * GEO ŠIFARNIK NA OVOJ FORMI (migracija 0001_01_01_000016, grupa 5) — produktni zahtjev je da
 * šifarnik bude predlog i osnova filtera, ali da na kraju "mora moći biti bilo koji grad, bilo
 * koja država". Zato su izabrana dva RAZLIČITA obrasca, svjesno:
 *
 *  - `city` je `TextInput` + `datalist()` (Filament\Forms\Components\Concerns\HasDatalistOptions),
 *    NE `Select`. Filament `Select` je po ponašanju zatvorena lista: vrijednost koja nije među
 *    `options()` se u UI-u ne može unijeti, a `createOptionUsing` bi značilo da osoblje ordinacije
 *    upisuje u GLOBALNU tabelu `cities` (šifarnik nije tenant podatak). HTML `<datalist>` po
 *    specifikaciji SAMO predlaže i nikad ne ograničava slobodan unos — to je jedini obrazac koji
 *    stvarno zadovoljava produktni zahtjev bez dodatnih pisanja u šifarnik.
 *
 *  - `country_code` i `subdivision_code` SU `Select`, jer su to kodovi (ISO 3166-1 alpha-2 i
 *    ISO 3166-2), ne slobodni tekst — pogrešno ukucan kod tiho isključi lokaciju iz fiskalizacije
 *    i entitetskih praznika. Da lista ipak nikad ne bude tvrdo ograničenje, opcije se grade kao
 *    UNIJA šifarnika i TRENUTNO SAČUVANE vrijednosti: kod koji nije u šifarniku (starija lokacija,
 *    država koja još nije unesena) ostaje vidljiv i preživi snimanje umjesto da bude tiho
 *    obrisan. Baza to i dopušta — `locations.country_code`/`subdivision_code` nemaju FK.
 */
class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.osnovni_podaci'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(PracticeLang::t('practice.ui.naziv'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('timezone')
                            ->label(PracticeLang::t('practice.ui.vremenska_zona'))
                            ->required()
                            ->default('Europe/Sarajevo')
                            ->maxLength(255),
                        Select::make('country_code')
                            ->label(PracticeLang::t('practice.ui.drzava'))
                            ->options(fn (mixed $state): array => self::countryOptions($state))
                            ->searchable()
                            // `live()` je funkcionalno neophodan, ne kozmetika: promjena države
                            // mora osvježiti i predloge gradova i listu entiteta ispod.
                            ->live()
                            ->default('BA')
                            ->helperText(PracticeLang::t('practice.ui.lista_pocinje_drzavama_regiona_ostale_ostaju_dos')),
                        Select::make('subdivision_code')
                            ->label(PracticeLang::t('practice.ui.entitet_regija'))
                            ->options(fn (callable $get, mixed $state): array => self::subdivisionOptions($get, $state))
                            // Nullable i BEZ `required()`: van BiH šifarnik entiteta još ne postoji,
                            // a prazna vrijednost je legitimna (`public_holidays.subdivision_code`
                            // NULL = državni nivo). Vidljiv samo kad ima šta ponuditi.
                            ->visible(fn (callable $get, mixed $state): bool => self::subdivisionOptions($get, $state) !== [])
                            ->helperText(PracticeLang::t('practice.ui.fiskalna_jurisdikcija_i_entitetski_praznici_bih')),
                    ]),
                Section::make(PracticeLang::t('practice.ui.adresa'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('street')
                            ->label(PracticeLang::t('practice.ui.ulica'))
                            ->maxLength(255),
                        // Slobodan unos + predlozi iz šifarnika (vidi docblock klase). Predlaže se
                        // CIJELA lista gradova izabrane države, a ne filtrirana po ukucanom tekstu
                        // — sužavanje po unosu radi sam browser nad `<datalist>`-om, bez round-tripa
                        // na server. Grad koji nije u šifarniku i dalje se snima kako je unesen.
                        GeoFields::citySelect('city', 'geo_city_id', 'country_code'),
                        TextInput::make('city')
                            ->label(PracticeLang::t('practice.ui.grad'))
                            ->maxLength(255)
                            ->datalist(fn (callable $get): array => app(CityLookup::class)->suggestNames(
                                term: '',
                                countryCode: is_string($get('country_code')) ? $get('country_code') : null,
                                limit: CityLookup::MAX_LIMIT,
                            )),
                        TextInput::make('municipality')
                            ->label(PracticeLang::t('practice.ui.opstina'))
                            ->maxLength(255),
                        TextInput::make('postal_code')
                            ->label(PracticeLang::t('practice.ui.postanski_broj'))
                            ->maxLength(20),
                        KeyValue::make('address')
                            ->label(PracticeLang::t('practice.ui.dodatni_podaci_adrese'))
                            ->default([])
                            ->columnSpanFull(),
                    ]),
                Section::make(PracticeLang::t('practice.ui.status_i_hitna_dostupnost'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('active')
                            ->label(PracticeLang::t('practice.ui.aktivna'))
                            ->default(true),
                        Toggle::make('public_listed')
                            ->label(PracticeLang::t('practice.ui.vidljiva_u_javnom_direktorijumu'))
                            // Samostalno registrovana ordinacija je `pending` dok je platforma ne
                            // provjeri: lazna ordinacija u imeniku bi bila rizik za pacijente.
                            ->disabled(fn (): bool => self::organizationPending())
                            ->helperText(fn (): ?string => self::organizationPending() ? PracticeLang::t('practice.location.helpers.listing_pending') : null),
                        TagsInput::make('widget_origins')
                            ->label(PracticeLang::t('practice.location.fields.widget_origins'))
                            ->placeholder(PracticeLang::t('practice.ui.https'))
                            ->nestedRecursiveRules(['regex:#^https://[a-z0-9.-]+(:[0-9]+)?$#i'])
                            ->helperText(fn (mixed $record): string => $record instanceof Location && is_string($record->public_slug) && $record->public_slug !== ''
                                ? PracticeLang::t('practice.location.helpers.widget_code', ['code' => '<script src="'.url('/widget.js').'" data-nadjitermin="'.$record->public_slug.'" async></script>'])
                                : PracticeLang::t('practice.location.helpers.widget_no_slug'))
                            ->columnSpanFull(),
                        TextInput::make('google_review_url')
                            ->label(PracticeLang::t('practice.location.fields.google_review_url'))
                            ->helperText(PracticeLang::t('practice.location.helpers.google_review_url'))
                            ->url()
                            ->rule('starts_with:https://')
                            ->maxLength(500)
                            ->columnSpanFull(),
                        TextInput::make('patient_cancel_notice_hours')
                            ->label(PracticeLang::t('practice.location.fields.patient_cancel_notice_hours'))
                            ->helperText(PracticeLang::t('practice.location.helpers.patient_cancel_notice_hours'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(168)
                            ->default(24)
                            ->required(),
                        TextInput::make('booking_min_notice_minutes')
                            ->label(PracticeLang::t('practice.location.fields.booking_min_notice_minutes'))
                            ->helperText(PracticeLang::t('practice.location.helpers.booking_min_notice_minutes'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(10080)
                            ->default(30)
                            ->required(),
                        TextInput::make('booking_max_advance_days')
                            ->label(PracticeLang::t('practice.location.fields.booking_max_advance_days'))
                            ->helperText(PracticeLang::t('practice.location.helpers.booking_max_advance_days'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(730)
                            ->default(90)
                            ->required(),
                        TextInput::make('deposit_hold_minutes')
                            ->label(PracticeLang::t('practice.deposits.fields.hold_minutes'))
                            ->helperText(PracticeLang::t('practice.deposits.hints.hold_minutes'))
                            ->numeric()
                            ->integer()
                            ->minValue(5)
                            ->maxValue(15)
                            ->default(15)
                            ->required(),
                    ]),
                Section::make(PracticeLang::t('growth.rules.section'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('max_bookings_per_day')
                            ->label(PracticeLang::t('growth.rules.max_bookings_per_day'))
                            ->helperText(PracticeLang::t('growth.rules.max_bookings_per_day_hint'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000),
                        Toggle::make('patient_self_cancel')
                            ->label(PracticeLang::t('growth.rules.patient_self_cancel'))
                            ->default(true),
                        Toggle::make('patient_self_reschedule')
                            ->label(PracticeLang::t('growth.rules.patient_self_reschedule'))
                            ->default(true),
                        TextInput::make('patient_reschedule_notice_hours')
                            ->label(PracticeLang::t('growth.rules.patient_reschedule_notice_hours'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(720)
                            ->default(24)
                            ->required(),
                        TextInput::make('patient_max_reschedules')
                            ->label(PracticeLang::t('growth.rules.patient_max_reschedules'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(20)
                            ->default(2)
                            ->required(),
                    ]),
            ]);
    }

    /**
     * Šifarnik država (fokus tržište prvo) UNIJA trenutno sačuvane vrijednosti — vidi docblock
     * klase: `Select` ne smije tiho obrisati kod koji nije u šifarniku.
     *
     * @return array<string, string>
     */
    private static function countryOptions(mixed $state): array
    {
        return SubdivisionCatalog::withStoredValue(
            app(CityLookup::class)->countryOptions(),
            $state,
        );
    }

    /**
     * Poddjele zavise od izabrane države (za sada samo BiH — vidi SubdivisionCatalog). Za ostale
     * države lista je prazna, pa je polje skriveno umjesto da nudi prazan `Select`.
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

    private static function organizationPending(): bool
    {
        $org = app(TenantContext::class)->id();

        return $org !== null && Organization::query()->whereKey($org)->value('status') === 'pending';
    }
}

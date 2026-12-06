<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationClosures\Schemas;

use App\Domain\Directory\Languages\UiLocale;
use App\Enums\ClosureType;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T1003. `organization_id`/`created_by` namjerno NISU polja na formi — puni se iz
 * TenantContext/CurrentUserContext (vidi Pages\CreateLocationClosure), isti obrazac kao
 * Locations\Schemas\LocationForm. `published` takodje namjerno NIJE polje ovdje — mijenja se
 * ISKLJUCIVO preko Tables\LocationClosuresTable "Objavi" akcije koja zove
 * App\Domain\Availability\ClosureService::publish(), nikad direktno kroz formu.
 *
 * `period_start`/`period_end` NISU kolone na modelu (kolona je jedinstven `tstzrange` period) —
 * virtuelna polja koja Pages\Create/EditLocationClosure sastave u
 * App\Support\Database\Values\TimeRange, isti obrazac kao EmergencyDutyShiftForm
 * slot_start/slot_end.
 *
 * `location_id` je namjerno opciono (nullable kolona u db/schema.sql sekcija 03) — prazno znaci
 * kolektivno zatvaranje cijele organizacije (ClosureService::blockingIntervalSet tretira
 * location_id IS NULL kao "sve lokacije organizacije").
 *
 * `public_message_{jezik}` polja su virtuelna, po jednom Textarea-u za svaki od tacno 6 UI jezika
 * (App\Domain\Directory\Languages\UiLocale) — sastavljaju se u `public_message` jsonb kolonu u
 * Pages\Create/EditLocationClosure. Namjerno prost obrazac (bez posebne lokalizovane komponente).
 */
class LocationClosureForm
{
    /** @return array<string, string> */
    public static function closureTypeOptions(): array
    {
        return [
            ClosureType::AnnualLeave->value => 'Godišnji odmor',
            ClosureType::PublicHoliday->value => 'Državni praznik',
            ClosureType::Renovation->value => 'Renoviranje',
            ClosureType::Other->value => 'Ostalo',
        ];
    }

    /**
     * Labele za tacno 6 UI jezika (FR-011) — isti skup kao UiLocale::values().
     *
     * @return array<string, string>
     */
    public static function languageLabels(): array
    {
        return [
            UiLocale::Bosnian->value => 'Bosanski',
            UiLocale::Serbian->value => 'Srpski',
            UiLocale::Croatian->value => 'Hrvatski',
            UiLocale::Slovenian->value => 'Slovenački',
            UiLocale::Macedonian->value => 'Makedonski',
            UiLocale::English->value => 'Engleski',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.zatvaranje'))
                    ->columns(2)
                    ->schema([
                        Select::make('location_id')
                            ->label(PracticeLang::t('practice.ui.lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->helperText(PracticeLang::t('practice.ui.ostavite_prazno_za_zatvaranje_cijele_organizacij'))
                            ->columnSpanFull(),
                        Select::make('closure_type')
                            ->label(PracticeLang::t('practice.ui.vrsta_zatvaranja'))
                            ->options(self::closureTypeOptions())
                            ->required(),
                        Select::make('substitute_location_id')
                            ->label(PracticeLang::t('practice.ui.zamjenska_lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->helperText(PracticeLang::t('practice.ui.opciono_gdje_uputiti_pacijente_dok_je_ova_lokaci')),
                        Toggle::make('blocks_booking')
                            ->label(PracticeLang::t('practice.ui.blokira_zakazivanje'))
                            ->default(true)
                            ->helperText(PracticeLang::t('practice.ui.iskljuceno_zatvaranje_je_samo_informativno_i_ne')),
                    ]),
                Section::make(PracticeLang::t('practice.ui.period'))
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('period_start')
                            ->label(PracticeLang::t('practice.ui.pocetak'))
                            ->native(false)
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('period_end')
                            ->label(PracticeLang::t('practice.ui.kraj'))
                            ->native(false)
                            ->seconds(false)
                            ->required()
                            ->after('period_start'),
                    ]),
                Section::make(PracticeLang::t('practice.ui.javna_poruka'))
                    ->description(PracticeLang::t('practice.ui.lokalizovana_poruka_prikazana_pacijentima_na_jav'))
                    ->columns(2)
                    ->schema(
                        collect(self::languageLabels())
                            ->map(fn (string $label, string $code) => Textarea::make("public_message_{$code}")
                                ->label($label)
                                ->rows(2))
                            ->values()
                            ->all()
                    ),
            ]);
    }
}

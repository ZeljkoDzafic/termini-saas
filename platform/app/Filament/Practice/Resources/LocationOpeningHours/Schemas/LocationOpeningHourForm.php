<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationOpeningHours\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T1001. `organization_id` namjerno NIJE polje na formi — puni se iz TenantContext
 * (vidi Pages\CreateLocationOpeningHour), isto obrazloženje kao Locations\Schemas\LocationForm.
 *
 * `effective_from`/`effective_to` NISU kolone na modelu (kolona je jedinstven `daterange`
 * effective_range) — virtuelna polja koja Pages\Create/EditLocationOpeningHour sastave u
 * App\Support\Database\Values\DateRange. Prazna oba polja = neograničeno važenje (isto značenje
 * kao `new DateRange(null, null)` u tests/Feature/Availability/Support/BookingFixtures).
 *
 * Weekday brojevi prate CarbonImmutable::dayOfWeek (0 = nedjelja ... 6 = subota), isto kao
 * tests/Feature/Availability/IntervalPropertyTest (npr. `weekday: 0` za nedjelju).
 */
class LocationOpeningHourForm
{
    /** @return array<int, string> */
    public static function weekdayOptions(): array
    {
        return [
            0 => 'Nedjelja',
            1 => 'Ponedjeljak',
            2 => 'Utorak',
            3 => 'Srijeda',
            4 => 'Četvrtak',
            5 => 'Petak',
            6 => 'Subota',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.radno_vrijeme'))
                    ->columns(2)
                    ->schema([
                        Select::make('location_id')
                            ->label(PracticeLang::t('practice.ui.lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('weekday')
                            ->label(PracticeLang::t('practice.ui.dan_u_sedmici'))
                            ->options(self::weekdayOptions())
                            ->required(),
                        TimePicker::make('opens_at')
                            ->label(PracticeLang::t('practice.ui.otvara_u'))
                            ->seconds(false)
                            ->required(),
                        TimePicker::make('closes_at')
                            ->label(PracticeLang::t('practice.ui.zatvara_u'))
                            ->seconds(false)
                            ->required()
                            ->after('opens_at')
                            ->helperText(PracticeLang::t('practice.ui.za_pauzu_za_rucak_unesite_dva_reda_istog_dana_np')),
                        Textarea::make('note')
                            ->label(PracticeLang::t('practice.ui.napomena'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make(PracticeLang::t('practice.ui.sezonska_varijanta'))
                    ->description(PracticeLang::t('practice.ui.ostavite_prazno_za_trajno_radno_vrijeme_bez_vrem'))
                    ->columns(2)
                    ->schema([
                        DatePicker::make('effective_from')
                            ->label(PracticeLang::t('practice.ui.vazi_od')),
                        DatePicker::make('effective_to')
                            ->label(PracticeLang::t('practice.ui.vazi_do'))
                            ->after('effective_from'),
                    ]),
            ]);
    }
}

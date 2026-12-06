<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\EmergencyDutyShifts\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T901. `organization_id` namjerno NIJE polje na formi — puni se iz lokacije
 * (App\Domain\Emergency\DutyShiftService::create() uzima organization_id sa Location modela), isto
 * obrazloženje kao Locations\Schemas\LocationForm.
 *
 * `slot_start`/`slot_end` NISU kolone na modelu (kolona je jedinstven `tstzrange` slot) — ovo su
 * virtuelna polja forme koja Pages\CreateEmergencyDutyShift i Pages\EditEmergencyDutyShift sastave
 * u App\Support\Database\Values\TimeRange prije nego što dođu do DutyShiftService.
 */
class EmergencyDutyShiftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.smjena'))
                    ->columns(2)
                    ->schema([
                        Select::make('location_id')
                            ->label(PracticeLang::t('practice.ui.lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        DateTimePicker::make('slot_start')
                            ->label(PracticeLang::t('practice.ui.pocetak_smjene'))
                            ->native(false)
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('slot_end')
                            ->label(PracticeLang::t('practice.ui.kraj_smjene'))
                            ->native(false)
                            ->seconds(false)
                            ->required()
                            ->after('slot_start')
                            ->helperText(PracticeLang::t('practice.ui.smjena_smije_preci_ponoc_npr_20_0008_00')),
                        Toggle::make('walk_in_only')
                            ->label(PracticeLang::t('practice.ui.samo_bez_zakazivanja_walk_in'))
                            ->helperText(PracticeLang::t('practice.ui.iskljuceno_smjena_je_i_dalje_bookable_kroz_redov'))
                            ->default(true),
                        TextInput::make('contact_phone')
                            ->label(PracticeLang::t('practice.ui.telefon_za_hitne_slucajeve'))
                            ->tel()
                            ->maxLength(50),
                    ]),
            ]);
    }
}

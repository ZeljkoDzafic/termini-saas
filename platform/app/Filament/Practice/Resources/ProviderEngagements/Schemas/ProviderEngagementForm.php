<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEngagements\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Models\Provider;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T102. `organization_id` namjerno NIJE polje na formi — puni se iz TenantContext
 * (vidi Pages\CreateProviderEngagement), isto obrazloženje kao Locations\Schemas\LocationForm.
 *
 * `provider_id` bira POSTOJEĆI globalni Provider zapis (Provider::query() namjerno BEZ tenant
 * filtera — provider je globalni identitet, isti stomatolog može raditi u više organizacija,
 * vidi Provider klasni komentar) — ovaj resurs ne kreira nove Provider zapise, samo angažman.
 * `location_id` Select je automatski ograničen na lokacije trenutne organizacije: Location ima
 * BelongsToTenant global scope koji filtrira opcije bez dodatne provjere ovdje (isti obrazac kao
 * Resources\Schemas\ResourceForm).
 *
 * `relationship_type`/`role` su plain text kolone bez DB CHECK-a (db/schema.sql sekcija 02) — nema
 * fiksnog skupa vrijednosti u šemi ni u postojećem kodu, zato ostaju slobodan tekst umjesto
 * izmišljenog Select popisa.
 */
class ProviderEngagementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.angazman_250'))
                    ->columns(2)
                    ->schema([
                        Select::make('provider_id')
                            ->label(PracticeLang::t('practice.ui.stomatolog'))
                            ->options(fn (): array => Provider::query()->orderBy('display_name')->pluck('display_name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('location_id')
                            ->label(PracticeLang::t('practice.ui.lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                        TextInput::make('relationship_type')
                            ->label(PracticeLang::t('practice.ui.tip_odnosa'))
                            ->helperText(PracticeLang::t('practice.ui.npr_employed_contractor_locum'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('role')
                            ->label(PracticeLang::t('practice.ui.uloga'))
                            ->default('dentist')
                            ->required()
                            ->maxLength(255),
                        DatePicker::make('starts_on')
                            ->label(PracticeLang::t('practice.ui.angazman_od'))
                            ->required(),
                        DatePicker::make('ends_on')
                            ->label(PracticeLang::t('practice.ui.angazman_do'))
                            ->after('starts_on')
                            ->helperText(PracticeLang::t('practice.ui.ostavite_prazno_za_angazman_bez_unaprijed_poznat')),
                    ]),
                Section::make(PracticeLang::t('practice.ui.booking_i_pacijenti'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('booking_enabled')
                            ->label(PracticeLang::t('practice.ui.dostupan_za_zakazivanje'))
                            ->default(true),
                        TextInput::make('max_bookings_per_day')
                            ->label(PracticeLang::t('growth.rules.engagement_max_bookings_per_day'))
                            ->helperText(PracticeLang::t('growth.rules.max_bookings_per_day_hint'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000),
                        Toggle::make('accepting_new_patients')
                            ->label(PracticeLang::t('practice.ui.prima_nove_pacijente'))
                            ->default(false),
                        TagsInput::make('age_groups')
                            ->label(PracticeLang::t('practice.ui.uzrasne_grupe'))
                            ->default([])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}

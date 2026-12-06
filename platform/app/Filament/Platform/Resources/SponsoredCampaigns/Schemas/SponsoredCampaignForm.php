<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Models\Organization;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * `location_id` opcije zavise od izabrane `organization_id` (reaktivan select) — bez ovoga bi
 * platform admin mogao slucajno vezati kampanju za lokaciju druge organizacije. `period` je
 * virtuelno rastavljen na `period_start`/`period_end` (isti obrazac kao
 * LocationOpeningHours\Schemas\LocationOpeningHourForm za effective_from/to), jer je stvarna
 * kolona jedinstven `tstzrange`.
 */
class SponsoredCampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('platform.kampanja'))
                    ->columns(2)
                    ->schema([
                        Select::make('organization_id')
                            ->label(PracticeLang::t('platform.ordinacija'))
                            ->options(fn (): array => Organization::query()->orderBy('public_name')->pluck('public_name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, callable $set) => $set('location_id', null)),
                        Select::make('location_id')
                            ->label(PracticeLang::t('platform.lokacija_opciono'))
                            ->options(function (Get $get): array {
                                $organizationId = $get('organization_id');

                                if (! is_string($organizationId) || $organizationId === '') {
                                    return [];
                                }

                                return Location::withoutTenantScope()
                                    ->where('organization_id', $organizationId)
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all();
                            })
                            ->searchable(),
                        TextInput::make('budget')
                            ->label(PracticeLang::t('platform.budzet'))
                            ->numeric()
                            ->prefix(PracticeLang::t('platform.km')),
                        TextInput::make('disclosure_label')
                            ->label(PracticeLang::t('platform.oznaka_reklame'))
                            ->required()
                            ->minLength(1)
                            ->default('Sponsored')
                            ->helperText(PracticeLang::t('platform.nikad_ne_smije_biti_prazna_sponzorisan_rezultat_')),
                        DateTimePicker::make('period_start')
                            ->label(PracticeLang::t('platform.pocetak'))
                            ->required(),
                        DateTimePicker::make('period_end')
                            ->label(PracticeLang::t('platform.kraj'))
                            ->required()
                            ->after('period_start'),
                        Toggle::make('active')
                            ->label(PracticeLang::t('platform.aktivna'))
                            ->default(true),
                    ]),
            ]);
    }
}

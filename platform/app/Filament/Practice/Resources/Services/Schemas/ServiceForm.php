<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Services\Schemas;

use App\Enums\BookingMode;
use App\Enums\DepositType;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Catalog\ServiceCategory;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T301. `organization_id` namjerno NIJE polje na formi — CreateService ga puni iz
 * TenantContext (vidi Pages\CreateService::mutateFormDataBeforeCreate), isto obrazloženje kao
 * Locations\Schemas\LocationForm (Ustav §3, osoblje ne bira za koju organizaciju kreira uslugu).
 */
class ServiceForm
{
    /**
     * @return array<string, string>
     */
    private static function depositTypes(): array
    {
        return array_combine(
            DepositType::values(),
            array_map(fn (DepositType $type): string => PracticeLang::t('practice.deposits.types.'.$type->value), DepositType::cases()),
        );
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.osnovni_podaci'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(PracticeLang::t('practice.ui.naziv_usluge'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('category')
                            ->label(PracticeLang::t('practice.ui.kategorija'))
                            // Prijedlozi su prevedeni nazivi; slobodan unos ostaje moguc.
                            ->datalist(fn (): array => array_values(ServiceCategory::options()))
                            ->formatStateUsing(fn (?string $state): ?string => ServiceCategory::label($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => ServiceCategory::codeFor($state))
                            ->required()
                            ->maxLength(255),
                        Select::make('booking_mode')
                            ->label(PracticeLang::t('practice.ui.nacin_zakazivanja'))
                            ->options([
                                BookingMode::Direct->value => PracticeLang::t('practice.ui.direktno'),
                                BookingMode::Indirect->value => PracticeLang::t('practice.ui.indirektno_potvrda_osoblja'),
                                BookingMode::StaffOnly->value => PracticeLang::t('practice.ui.samo_osoblje'),
                            ])
                            ->required()
                            ->native(false),
                    ]),
                Section::make(PracticeLang::t('practice.ui.trajanje_i_buffer'))
                    ->columns(3)
                    ->schema([
                        TextInput::make('duration_min')
                            ->label(PracticeLang::t('practice.ui.trajanje_min'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                        TextInput::make('buffer_before_min')
                            ->label(PracticeLang::t('practice.ui.buffer_prije_min'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        TextInput::make('buffer_after_min')
                            ->label(PracticeLang::t('practice.ui.buffer_poslije_min'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                    ]),
                Section::make(PracticeLang::t('practice.deposits.fields.deposit_type'))
                    ->columns(2)
                    ->schema([
                        Select::make('deposit_type')
                            ->label(PracticeLang::t('practice.deposits.fields.deposit_type'))
                            ->options(self::depositTypes())
                            ->default(DepositType::None->value)
                            ->live()
                            ->required(),
                        TextInput::make('deposit_value')
                            ->label(PracticeLang::t('practice.deposits.fields.deposit_value'))
                            ->helperText(PracticeLang::t('practice.deposits.hints.deposit_value'))
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(fn (callable $get): float => $get('deposit_type') === DepositType::Percent->value ? 100.0 : 99999999.99)
                            ->step('0.01')
                            ->default(0)
                            ->visible(fn (callable $get): bool => $get('deposit_type') !== DepositType::None->value)
                            ->required(fn (callable $get): bool => $get('deposit_type') !== DepositType::None->value)
                            // CHECK u bazi: bez depozita je iznos uvijek 0.
                            ->dehydrateStateUsing(fn (mixed $state, callable $get): mixed => $get('deposit_type') === DepositType::None->value ? 0 : $state),
                    ]),
                Section::make(PracticeLang::t('practice.service.aftercare'))
                    ->description(PracticeLang::t('practice.service.aftercare_hint'))
                    ->schema([
                        Textarea::make('aftercare_instructions')
                            ->hiddenLabel()
                            ->rows(4)
                            ->maxLength(2000),
                    ]),
                Section::make(PracticeLang::t('practice.ui.vidljivost_i_hitni_slucajevi'))
                    ->columns(3)
                    ->schema([
                        Toggle::make('public')
                            ->label(PracticeLang::t('practice.ui.vidljiva_u_javnom_direktorijumu'))
                            ->default(false),
                        Toggle::make('emergency')
                            ->label(PracticeLang::t('practice.ui.hitna_usluga'))
                            ->live()
                            ->default(false),
                        TextInput::make('emergency_reserve_slots_per_day')
                            ->label(PracticeLang::t('practice.ui.rezervisani_hitni_termini_dan'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (callable $get): bool => (bool) $get('emergency'))
                            ->required(fn (callable $get): bool => (bool) $get('emergency')),
                    ]),
            ]);
    }
}

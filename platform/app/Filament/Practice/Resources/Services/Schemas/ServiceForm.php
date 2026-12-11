<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Services\Schemas;

use App\Domain\Crm\CrmSettingsRepository;
use App\Domain\OnlineMeetings\MeetingUrlValidator;
use App\Enums\BookingMode;
use App\Enums\DepositType;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Catalog\ServiceCategory;
use App\Support\Tenancy\TenantContext;
use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                        TextInput::make('resource_quantity')
                            ->label(__('portal_self.resource_quantity'))
                            ->helperText(__('portal_self.resource_quantity_help'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(10)
                            ->default(1)
                            ->required(),
                        TextInput::make('group_capacity')
                            ->label(__('service_ext.group_capacity'))
                            ->helperText(__('service_ext.group_capacity_help'))
                            ->numeric()
                            ->integer()
                            ->minValue(2)
                            ->maxValue(200)
                            ->nullable()
                            // Depozit za grupne termine nije podrzan: uz depozit kapacitet se ne cuva.
                            ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => ($get('deposit_type') ?? DepositType::None->value) === DepositType::None->value && $state !== null && $state !== '' && is_numeric($state) ? (int) $state : null),
                        ColorPicker::make('color')
                            ->label(__('portal_self.service_color'))
                            ->helperText(__('portal_self.service_color_help'))
                            ->regex('/^#[0-9a-fA-F]{6}$/')
                            ->nullable(),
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
                            // C02: zadani nacin je postavka biznisa (Postavke klijentske baze); vrijedi samo za NOVE usluge.
                            ->default(fn (): string => app(CrmSettingsRepository::class)->defaultBookingMode(app(TenantContext::class)->id())->value)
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
                Section::make(PracticeLang::t('growth.rules.section'))
                    ->columns(3)
                    ->schema([
                        TextInput::make('max_bookings_per_day')
                            ->label(PracticeLang::t('growth.rules.max_bookings_per_day'))
                            ->helperText(PracticeLang::t('growth.rules.max_bookings_per_day_hint'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000),
                        TextInput::make('min_notice_minutes')
                            ->label(PracticeLang::t('growth.rules.service_min_notice_minutes'))
                            ->helperText(PracticeLang::t('growth.rules.override_hint'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(10080),
                        TextInput::make('max_advance_days')
                            ->label(PracticeLang::t('growth.rules.service_max_advance_days'))
                            ->helperText(PracticeLang::t('growth.rules.override_hint'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(730),
                    ]),
                Section::make(PracticeLang::t('growth.meeting.section'))
                    ->description(PracticeLang::t('growth.meeting.hint'))
                    ->columns(2)
                    ->schema([
                        Select::make('online_meeting_provider')
                            ->label(PracticeLang::t('growth.meeting.provider'))
                            ->options(array_combine(MeetingUrlValidator::PROVIDERS, array_map(fn (string $p): string => PracticeLang::t('growth.meeting.providers.'.$p), MeetingUrlValidator::PROVIDERS)))
                            ->placeholder(PracticeLang::t('growth.meeting.none'))
                            ->live()
                            ->native(false),
                        TextInput::make('online_meeting_url')
                            ->label(PracticeLang::t('growth.meeting.url'))
                            ->helperText(PracticeLang::t('growth.meeting.url_hint'))
                            ->url()
                            ->maxLength(500)
                            ->visible(fn (Get $get): bool => $get('online_meeting_provider') !== null && $get('online_meeting_provider') !== '')
                            ->required(fn (Get $get): bool => in_array($get('online_meeting_provider'), ['zoom', 'meet', 'teams', 'other'], true))
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                $provider = $get('online_meeting_provider');

                                if (is_string($value) && $value !== '' && is_string($provider) && ! MeetingUrlValidator::isValid($provider, $value)) {
                                    $fail(PracticeLang::t('growth.meeting.url_invalid'));
                                }
                            }),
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
                Section::make(__('service_ext.variants_section'))
                    ->description(__('service_ext.variants_help'))
                    ->schema([
                        Repeater::make('variants')
                            ->relationship('variants')
                            ->hiddenLabel()
                            ->orderColumn('position')
                            ->addActionLabel(__('service_ext.variant_add'))
                            ->defaultItems(0)
                            ->columns(3)
                            ->mutateRelationshipDataBeforeCreateUsing(static function (array $data): array {
                                $data['organization_id'] = app(TenantContext::class)->id();

                                return $data;
                            })
                            ->schema([
                                TextInput::make('name')->label(__('service_ext.variant_name'))->required()->maxLength(120),
                                TextInput::make('duration_min')->label(__('service_ext.variant_duration'))->numeric()->integer()->minValue(1)->maxValue(1440)->required(),
                                TextInput::make('price_amount')->label(__('service_ext.variant_price'))->numeric()->minValue(0)->step('0.01'),
                            ]),
                    ]),
                Section::make(__('service_ext.phases_section'))
                    ->description(__('service_ext.phases_help'))
                    ->schema([
                        Repeater::make('phases')
                            ->relationship('phases')
                            ->hiddenLabel()
                            ->orderColumn('position')
                            ->addActionLabel(__('service_ext.phase_add'))
                            ->defaultItems(0)
                            ->columns(2)
                            ->mutateRelationshipDataBeforeCreateUsing(static function (array $data): array {
                                $data['organization_id'] = app(TenantContext::class)->id();

                                return $data;
                            })
                            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                $kinds = array_map(static fn (mixed $item): mixed => is_array($item) ? ($item['kind'] ?? null) : null, is_array($value) ? array_values($value) : []);

                                if ($kinds !== [] && ($kinds[0] !== 'active' || end($kinds) !== 'active')) {
                                    $fail(__('service_ext.phases_invalid'));
                                }
                            })
                            ->schema([
                                Select::make('kind')->label(__('service_ext.phase_kind'))->options(['active' => __('service_ext.phase_active'), 'passive' => __('service_ext.phase_passive')])->default('active')->required()->native(false),
                                TextInput::make('duration_min')->label(__('service_ext.phase_duration'))->numeric()->integer()->minValue(1)->maxValue(1440)->required(),
                            ]),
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

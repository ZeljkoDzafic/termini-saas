<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Crm\CrmSettingsRepository;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Enums\BookingMode;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * CRM postavke biznisa (samo vlasnik): program lojalnosti, rodjendanska cestitka i prag nedolazaka
 * za blokadu online zakazivanja. Sve je po defaultu iskljuceno.
 */
class CrmSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.practice.pages.crm-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'crm-postavke';

    protected static ?int $navigationSort = 6;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.settings.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('growth.settings.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    public function mount(): void
    {
        $org = app(TenantContext::class)->id();
        $settings = $org !== null ? app(CrmSettingsRepository::class)->forOrganization($org) : null;

        $this->formSchema()->fill($settings?->only([
            'loyalty_enabled', 'loyalty_points_per_visit', 'loyalty_redeem_threshold',
            'birthday_greeting_enabled', 'birthday_bonus_points', 'no_show_block_threshold', 'no_show_window_days', 'default_booking_mode',
        ]) ?? []);
    }

    private function formSchema(): Schema
    {
        $schema = $this->getSchema('form');
        assert($schema instanceof Schema);

        return $schema;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(PracticeLang::t('growth.settings.booking_section'))->columns(2)->schema([
                Select::make('default_booking_mode')
                    ->label(PracticeLang::t('growth.settings.default_booking_mode'))
                    ->helperText(PracticeLang::t('growth.settings.default_booking_mode_help'))
                    ->options([
                        BookingMode::Direct->value => PracticeLang::t('practice.ui.direktno'),
                        BookingMode::Indirect->value => PracticeLang::t('practice.ui.indirektno_potvrda_osoblja'),
                    ])
                    ->required()
                    ->native(false),
            ]),
            Section::make()->columns(2)->schema([
                Toggle::make('loyalty_enabled')->label(PracticeLang::t('growth.settings.loyalty_enabled'))->columnSpanFull(),
                TextInput::make('loyalty_points_per_visit')->label(PracticeLang::t('growth.settings.points_per_visit'))->numeric()->integer()->minValue(0)->maxValue(10000)->required(),
                TextInput::make('loyalty_redeem_threshold')->label(PracticeLang::t('growth.settings.redeem_threshold'))->numeric()->integer()->minValue(1)->maxValue(1000000)->required(),
                Toggle::make('birthday_greeting_enabled')->label(PracticeLang::t('growth.settings.birthday_enabled'))->columnSpanFull(),
                TextInput::make('birthday_bonus_points')->label(PracticeLang::t('growth.settings.birthday_bonus'))->numeric()->integer()->minValue(0)->maxValue(10000)->required(),
                TextInput::make('no_show_block_threshold')->label(PracticeLang::t('growth.settings.no_show_threshold'))->numeric()->integer()->minValue(1)->maxValue(50),
                TextInput::make('no_show_window_days')->label(PracticeLang::t('growth.settings.no_show_window'))->numeric()->integer()->minValue(1)->maxValue(1095)->required(),
            ]),
        ]);
    }

    public function save(): void
    {
        $org = app(TenantContext::class)->id();

        if ($org === null || ! self::canAccess()) {
            return;
        }

        $state = $this->formSchema()->getState();
        $settings = app(CrmSettingsRepository::class)->forOrganization($org);
        $int = static fn (string $key, int $default): int => isset($state[$key]) && is_numeric($state[$key]) ? (int) $state[$key] : $default;
        $threshold = isset($state['no_show_block_threshold']) && is_numeric($state['no_show_block_threshold']) ? (int) $state['no_show_block_threshold'] : null;
        $settings->forceFill([
            'loyalty_enabled' => ($state['loyalty_enabled'] ?? false) === true,
            'loyalty_points_per_visit' => $int('loyalty_points_per_visit', 10),
            'loyalty_redeem_threshold' => $int('loyalty_redeem_threshold', 100),
            'birthday_greeting_enabled' => ($state['birthday_greeting_enabled'] ?? false) === true,
            'birthday_bonus_points' => $int('birthday_bonus_points', 0),
            'no_show_block_threshold' => $threshold,
            'no_show_window_days' => $int('no_show_window_days', 180),
            'default_booking_mode' => ($state['default_booking_mode'] ?? null) === BookingMode::Indirect->value ? BookingMode::Indirect->value : BookingMode::Direct->value,
            'updated_at' => now(),
        ])->save();

        Notification::make()->title(PracticeLang::t('growth.crm.saved'))->success()->send();
    }
}

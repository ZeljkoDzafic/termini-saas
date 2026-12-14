<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Billing\Fiscalization\Ofs\FiscalRouting;
use App\Domain\Billing\Fiscalization\Ofs\FiscalSettingsService;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\FiscalInvoiceState;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\FiscalOutbox;
use App\Models\FiscalSetting;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalOperatingMode;
use App\Support\Fiscal\FiscalTransport;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Fiskalizacija (OFS, Republika Srpska): postavke, test veze (bez izdavanja racuna) i stanje
 * uredjaja/reda. Samo vlasnik. API kljuc se NE prikazuje nikad (samo "postavljen"); PIN
 * bezbjednosnog elementa se NE unosi ovdje nego na uredjaju.
 */
class FiscalSettings extends Page
{
    protected string $view = 'filament.practice.pages.fiscal-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?string $slug = 'fiskalizacija';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.fiscal.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.fiscal.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label(PracticeLang::t('practice.fiscal.edit'))
                ->icon('heroicon-o-cog-6-tooth')
                ->fillForm(function (): array {
                    $s = $this->setting();

                    return [
                        'mode' => $s?->mode->value ?? FiscalOperatingMode::Off->value,
                        'transport' => $s?->transport->value ?? FiscalTransport::Local->value,
                        'base_url' => $s?->base_url,
                        'device_serial' => $s?->device_serial,
                        'cashier' => $s?->cashier,
                        'default_tax_label' => $s?->default_tax_label,
                        'receipt_layout' => $s?->receipt_layout ?? 'Slip',
                        'training_mode' => $s?->training_mode ?? false,
                    ];
                })
                ->schema([
                    Select::make('mode')
                        ->label(PracticeLang::t('practice.fiscal.mode'))
                        ->helperText(PracticeLang::t('practice.fiscal.mode_help'))
                        ->options([
                            'off' => PracticeLang::t('practice.fiscal.mode_off'),
                            'optional' => PracticeLang::t('practice.fiscal.mode_optional'),
                            'required' => PracticeLang::t('practice.fiscal.mode_required'),
                        ])
                        ->required(),
                    Select::make('transport')
                        ->label(PracticeLang::t('practice.fiscal.transport'))
                        ->options([
                            'local' => PracticeLang::t('practice.fiscal.transport_local'),
                            'cloud' => PracticeLang::t('practice.fiscal.transport_cloud'),
                        ])
                        ->required(),
                    TextInput::make('base_url')
                        ->label(PracticeLang::t('practice.fiscal.base_url'))
                        ->helperText(PracticeLang::t('practice.fiscal.base_url_help'))
                        ->url()
                        ->maxLength(200),
                    TextInput::make('api_key')
                        ->label(PracticeLang::t('practice.fiscal.api_key'))
                        ->helperText(PracticeLang::t('practice.fiscal.api_key_help'))
                        ->password()
                        ->autocomplete(false)
                        ->maxLength(200),
                    TextInput::make('device_serial')
                        ->label(PracticeLang::t('practice.fiscal.serial'))
                        ->maxLength(80),
                    TextInput::make('cashier')
                        ->label(PracticeLang::t('practice.fiscal.cashier'))
                        ->maxLength(50),
                    Select::make('default_tax_label')
                        ->label(PracticeLang::t('practice.fiscal.default_tax_label'))
                        ->helperText(PracticeLang::t('practice.fiscal.default_tax_label_help'))
                        ->options(fn (): array => $this->taxLabelOptions())
                        ->placeholder('—'),
                    Select::make('receipt_layout')
                        ->label(PracticeLang::t('practice.fiscal.layout'))
                        ->options(['Slip' => PracticeLang::t('practice.fiscal.layout_slip'), 'Invoice' => PracticeLang::t('practice.fiscal.layout_a4')])
                        ->required(),
                    Toggle::make('training_mode')
                        ->label(PracticeLang::t('practice.fiscal.training'))
                        ->helperText(PracticeLang::t('practice.fiscal.training_help'))
                        ->visible(fn (): bool => FiscalRouting::trainingAllowed()),
                ])
                ->action(function (array $data): void {
                    $user = $this->owner();
                    // Slika racuna: Slip -> PNG, A4 (Invoice) -> PDF (OFS receiptImageFormat).
                    $data['image_format'] = ($data['receipt_layout'] ?? 'Slip') === 'Invoice' ? 'Pdf' : 'Png';

                    try {
                        app(FiscalSettingsService::class)->save($this->organizationId(), $data, $user);
                    } catch (FiscalConfigurationException $e) {
                        Notification::make()->title(PracticeLang::t('practice.fiscal.invalid'))->body($e->getMessage())->danger()->send();

                        throw new Halt;
                    }

                    Notification::make()->title(PracticeLang::t('practice.fiscal.saved'))->success()->send();
                }),
            Action::make('test')
                ->label(PracticeLang::t('practice.fiscal.test'))
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->visible(fn (): bool => $this->setting() instanceof FiscalSetting)
                ->action(function (): void {
                    $user = $this->owner();

                    try {
                        $status = app(FiscalSettingsService::class)->testConnection($this->organizationId(), $user);
                    } catch (FiscalConfigurationException) {
                        Notification::make()->title(PracticeLang::t('practice.fiscal.test_blocked'))->warning()->send();

                        return;
                    }

                    $status->isReady()
                        ? Notification::make()->title(PracticeLang::t('practice.fiscal.test_ok'))->success()->send()
                        : Notification::make()->title(PracticeLang::t('practice.fiscal.test_failed'))->body(FiscalInvoiceState::reasonLabel($status->problem))->warning()->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $setting = $this->setting();
        $organizationId = $this->organizationId();

        return [
            'setting' => $setting,
            'platformEnabled' => FiscalRouting::globallyEnabled(),
            'state' => $setting?->device_state,
            'summary' => app(FiscalSettingsService::class)->queueSummary($organizationId),
            'recent' => FiscalOutbox::query()->where('organization_id', $organizationId)->orderByDesc('created_at')->limit(10)->get(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function taxLabelOptions(): array
    {
        $setting = $this->setting();
        $labels = is_array($setting?->device_state['tax_labels'] ?? null) ? array_keys($setting->device_state['tax_labels']) : [];

        if ($setting?->default_tax_label !== null) {
            $labels[] = $setting->default_tax_label;
        }

        $options = [];
        foreach (array_unique(array_map('strval', $labels)) as $label) {
            $options[$label] = $label;
        }

        return $options;
    }

    private function setting(): ?FiscalSetting
    {
        return app(FiscalSettingsService::class)->current($this->organizationId());
    }

    private function organizationId(): string
    {
        $org = app(TenantContext::class)->id();
        abort_unless($org !== null, 403);

        return $org;
    }

    private function owner(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && self::canAccess(), 403);

        return $user;
    }
}

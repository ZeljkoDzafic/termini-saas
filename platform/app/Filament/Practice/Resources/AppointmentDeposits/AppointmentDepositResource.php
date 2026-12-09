<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\AppointmentDeposits;

use App\Enums\DepositStatus;
use App\Filament\Practice\Resources\AppointmentDeposits\Pages\ListAppointmentDeposits;
use App\Filament\Practice\Resources\AppointmentDeposits\Tables\AppointmentDepositsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\AppointmentDeposit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Depoziti pri online rezervaciji (T-10): pregled i povrat/zadrzavanje. Depozit nastaje iskljucivo
 * kroz javnu rezervaciju (DepositService), pa nema Create ni Edit; svaka radnja ide kroz servis.
 * Pristup: AppointmentDepositPolicy (billing.read / billing.manage).
 */
class AppointmentDepositResource extends Resource
{
    protected static ?string $model = AppointmentDeposit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'depoziti';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.deposits.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.deposits.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.deposits.nav');
    }

    /** Odbrojava depozite kojima treba radnja osoblja (povrat novca). */
    public static function getNavigationBadge(): ?string
    {
        $count = AppointmentDeposit::query()->where('status', DepositStatus::RefundPending->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return AppointmentDepositsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointmentDeposits::route('/'),
        ];
    }
}

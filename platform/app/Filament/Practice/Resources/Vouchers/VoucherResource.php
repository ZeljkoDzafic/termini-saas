<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Vouchers;

use App\Filament\Practice\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Practice\Resources\Vouchers\Tables\VouchersTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Voucher;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Poklon bonovi (T-09): izdavanje, saldo, historija, otkazivanje. Bon nastaje i mijenja se
 * iskljucivo kroz VoucherService (dnevnik), pa nema Create ni Edit stranice; izdavanje je akcija liste.
 */
class VoucherResource extends Resource
{
    protected static ?string $model = Voucher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'bonovi';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.vouchers.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.vouchers.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.vouchers.nav');
    }

    public static function table(Table $table): Table
    {
        return VouchersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVouchers::route('/'),
        ];
    }
}

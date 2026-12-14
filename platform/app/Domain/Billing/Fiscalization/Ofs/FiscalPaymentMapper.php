<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Enums\PaymentMethod;
use App\Support\Fiscal\FiscalPaymentType;

/**
 * Nas nacin placanja -> OFS paymentType. Online kartica (Monri) je `Card`; bankovni prenos
 * `WireTransfer`; osiguranje i digitalni novcanik `Other` (potvrditi sa OFS/PURS, pitanje 11.2/10).
 */
final class FiscalPaymentMapper
{
    public static function map(PaymentMethod $method): FiscalPaymentType
    {
        return match ($method) {
            PaymentMethod::Cash => FiscalPaymentType::Cash,
            PaymentMethod::Card => FiscalPaymentType::Card,
            PaymentMethod::BankTransfer => FiscalPaymentType::WireTransfer,
            PaymentMethod::Insurance, PaymentMethod::Wallet => FiscalPaymentType::Other,
            // Racuni sa bonom/paketom (avans) ne idu kroz outbox (FiscalAdvanceGuard); sigurnosna vrijednost.
            PaymentMethod::Voucher, PaymentMethod::Package => FiscalPaymentType::Voucher,
        };
    }
}

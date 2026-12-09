<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — vouchers.status CHECK constraint.
enum VoucherStatus: string
{
    case Active = 'active';
    case Redeemed = 'redeemed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

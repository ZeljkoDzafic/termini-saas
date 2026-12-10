<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — appointment_deposits.status CHECK constraint.
enum DepositStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Applied = 'applied';
    case RefundPending = 'refund_pending';
    case Refunded = 'refunded';
    case Forfeited = 'forfeited';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

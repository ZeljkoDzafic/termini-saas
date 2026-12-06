<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — payments.status CHECK constraint.
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
    case Refunded = 'refunded';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

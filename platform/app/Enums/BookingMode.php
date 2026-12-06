<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 06 — services.booking_mode CHECK constraint.
enum BookingMode: string
{
    case Direct = 'direct';
    case Indirect = 'indirect';
    case StaffOnly = 'staff_only';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

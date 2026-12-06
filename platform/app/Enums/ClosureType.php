<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 03 — location_closures.closure_type CHECK constraint.
enum ClosureType: string
{
    case AnnualLeave = 'annual_leave';
    case PublicHoliday = 'public_holiday';
    case Renovation = 'renovation';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

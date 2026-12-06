<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 03 — provider_absences.absence_type CHECK constraint.
enum AbsenceType: string
{
    case AnnualLeave = 'annual_leave';
    case Sick = 'sick';
    case Training = 'training';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

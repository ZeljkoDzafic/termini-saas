<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 03 — provider_absences.visibility CHECK constraint.
enum AbsenceVisibility: string
{
    case BusyMaskOnly = 'busy_mask_only';
    case Details = 'details';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

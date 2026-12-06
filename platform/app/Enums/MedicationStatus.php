<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 05 — medications.medication_status CHECK constraint.
enum MedicationStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Stopped = 'stopped';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

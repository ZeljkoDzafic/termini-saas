<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 05 — conditions.clinical_status CHECK constraint.
enum ConditionClinicalStatus: string
{
    case Active = 'active';
    case Resolved = 'resolved';
    case Remission = 'remission';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

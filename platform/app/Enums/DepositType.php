<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 06 — services.deposit_type CHECK constraint.
enum DepositType: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

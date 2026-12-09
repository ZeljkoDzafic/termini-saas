<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — client_packages.status CHECK constraint.
enum ClientPackageStatus: string
{
    case Active = 'active';
    case Exhausted = 'exhausted';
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

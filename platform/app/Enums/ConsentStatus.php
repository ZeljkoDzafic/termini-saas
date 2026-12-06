<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 01 — nativni PostgreSQL ENUM tip `consent_status`.
enum ConsentStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

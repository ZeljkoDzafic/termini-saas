<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 02 — provider_licenses.status CHECK constraint.
enum LicenseStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Suspended = 'suspended';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 02 — locations.geocode_status CHECK constraint.
enum GeocodeStatus: string
{
    case Pending = 'pending';
    case Geocoded = 'geocoded';
    case Failed = 'failed';
    case Manual = 'manual';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

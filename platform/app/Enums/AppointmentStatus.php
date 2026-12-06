<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 01 — nativni PostgreSQL ENUM tip `appointment_status`.
enum AppointmentStatus: string
{
    case Requested = 'requested';
    case Held = 'held';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

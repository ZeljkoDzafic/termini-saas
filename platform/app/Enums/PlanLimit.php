<?php

declare(strict_types=1);

namespace App\Enums;

// Ogranicenja SaaS plana (config/plans.php, ključ `limits`).
enum PlanLimit: string
{
    case Staff = 'staff';
    case Locations = 'locations';
    case AppointmentsPerMonth = 'appointments_per_month';
    case ReminderMessagesPerMonth = 'reminder_messages_per_month';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 05 — treatment_plans.status CHECK constraint.
enum TreatmentPlanStatus: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

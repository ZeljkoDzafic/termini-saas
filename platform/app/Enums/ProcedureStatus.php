<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 05 — procedures.status CHECK constraint.
enum ProcedureStatus: string
{
    case Planned = 'planned';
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

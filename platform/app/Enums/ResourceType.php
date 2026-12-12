<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 04 — resources.resource_type CHECK constraint.
enum ResourceType: string
{
    case Chair = 'chair';
    case Room = 'room';
    case Equipment = 'equipment';
    case Table = 'table';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

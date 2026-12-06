<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 08 — reviews.status CHECK constraint.
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Removed = 'removed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — price_items.price_type CHECK constraint.
enum PriceType: string
{
    case Fixed = 'fixed';
    case Range = 'range';
    case EstimateAfterExam = 'estimate_after_exam';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

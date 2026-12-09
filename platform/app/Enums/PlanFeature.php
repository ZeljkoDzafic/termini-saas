<?php

declare(strict_types=1);

namespace App\Enums;

// Funkcije koje plan otkljucava (config/plans.php, ključ `features`).
enum PlanFeature: string
{
    case Deposits = 'deposits';
    case Vouchers = 'vouchers';
    case Packages = 'packages';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Clinical\TreatmentPlan;

use App\Models\TreatmentPlan;

/**
 * Predracun plana terapije: iznos u description['estimate'] (numericki string, 2 decimale), u
 * valuti organizacije. Bez nove kolone, jer je predracun dio sadrzaja plana (verzionise se kao
 * i opis).
 */
final class PlanEstimate
{
    public static function normalize(mixed $value): ?string
    {
        if (! is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    public static function of(TreatmentPlan $plan): ?string
    {
        $value = $plan->description['estimate'] ?? null;

        return is_string($value) && is_numeric($value) ? $value : null;
    }
}

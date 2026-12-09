<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\PlanLimit;
use RuntimeException;

/**
 * Baceno kad bi dodavanje (clan tima, lokacija, termin, poruka) prekoracilo ogranicenje plana.
 * Poruka je lokalizovana i bezbjedna za prikaz korisniku (bez internih identifikatora).
 */
final class PlanLimitExceededException extends RuntimeException
{
    public function __construct(
        public readonly PlanLimit $limit,
        public readonly int $max,
        public readonly string $planCode,
    ) {
        parent::__construct(self::translate($limit, $max, $planCode));
    }

    private static function translate(PlanLimit $limit, int $max, string $planCode): string
    {
        $line = __('practice.plans.errors.limit_reached', [
            'limit' => __('practice.plans.limits.'.$limit->value),
            'max' => $max,
            'plan' => __('practice.plans.names.'.$planCode),
        ]);

        return is_string($line) ? $line : $limit->value;
    }
}

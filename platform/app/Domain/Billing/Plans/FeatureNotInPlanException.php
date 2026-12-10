<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\PlanFeature;
use RuntimeException;

/**
 * Baceno kad biznis pokusa koristiti funkciju koju njegov plan ne otkljucava (npr. depozit na
 * Free/Start planu). Poruka je lokalizovana i bezbjedna za prikaz korisniku.
 */
final class FeatureNotInPlanException extends RuntimeException
{
    public function __construct(public readonly PlanFeature $feature, public readonly string $planCode)
    {
        $line = __('practice.plans.errors.feature_missing', [
            'feature' => __('practice.plans.features.'.$feature->value),
            'plan' => __('practice.plans.names.'.$planCode),
        ]);

        parent::__construct(is_string($line) ? $line : $feature->value);
    }
}

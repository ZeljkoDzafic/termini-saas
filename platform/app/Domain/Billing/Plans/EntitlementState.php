<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Models\Subscription;
use Carbon\CarbonImmutable;

/**
 * Stvarno vazeci plan biznisa i razlog zbog kojeg je to taj plan.
 *
 * `status` je jedna od: none (nema pretplate), unknown_plan, trial, trial_expired, active,
 * past_due, lapsed (placeni period istekao poslije dozvoljenog roka), cancelled. Samo `trial`,
 * `active` i `past_due` (u roku odgode) zadrzavaju placeni plan; sve ostalo pada na `free`
 * (fail-closed).
 */
final readonly class EntitlementState
{
    public function __construct(
        public Plan $plan,
        public string $status,
        public ?Subscription $subscription,
        public ?CarbonImmutable $periodEnd,
        public ?string $subscribedPlanCode,
    ) {}

    /**
     * Pretplata je placenog plana, ali je efektivni plan `free` (istek, otkaz, nepoznat plan).
     */
    public function isDegraded(): bool
    {
        return in_array($this->status, ['trial_expired', 'lapsed', 'unknown_plan', 'cancelled'], true);
    }

    public function isTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function trialDaysLeft(?CarbonImmutable $now = null): ?int
    {
        if (! $this->isTrial() || $this->periodEnd === null) {
            return null;
        }

        return max(0, (int) ceil(($now ?? CarbonImmutable::now())->diffInSeconds($this->periodEnd, false) / 86400));
    }
}

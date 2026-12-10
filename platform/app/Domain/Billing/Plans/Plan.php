<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\NotificationChannel;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;

/**
 * Jedan SaaS plan iz config/plans.php. `null` limit znaci "bez ogranicenja".
 */
final readonly class Plan
{
    /**
     * @param  array<string, int|null>  $limits  kljuc = PlanLimit vrijednost
     * @param  list<string>  $channels  NotificationChannel vrijednosti dozvoljene za podsjetnike
     * @param  list<string>  $features  PlanFeature vrijednosti
     */
    public function __construct(
        public string $code,
        public int $rank,
        public array $limits,
        public array $channels,
        public array $features,
        public ?string $pricingKey,
    ) {}

    public function limit(PlanLimit $limit): ?int
    {
        return $this->limits[$limit->value] ?? null;
    }

    public function hasFeature(PlanFeature $feature): bool
    {
        return in_array($feature->value, $this->features, true);
    }

    public function allowsChannel(NotificationChannel $channel): bool
    {
        return in_array($channel->value, $this->channels, true);
    }

    public function isFree(): bool
    {
        return $this->rank === 0;
    }
}

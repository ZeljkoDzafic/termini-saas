<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\InvalidSubscriptionTransitionException;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;

/**
 * T1206: `subscriptions.status` CHECK (db/schema.sql sekcija 09). start() uvijek kreira pretplatu
 * u `trialing` statusu (bez current_period — probni period se ne modelira kao tstzrange ovdje jer
 * schema ne propisuje obavezan pocetak/kraj probnog perioda); activate()/cancel() dalje mijenjaju
 * status preko ALLOWED_TRANSITIONS (isti stil kao TreatmentPlanService::ALLOWED_TRANSITIONS).
 */
final class SubscriptionService
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_TRANSITIONS = [
        'trialing' => ['active', 'cancelled'],
        'active' => ['past_due', 'cancelled'],
        'past_due' => ['active', 'cancelled'],
        'cancelled' => [],
    ];

    public function start(Organization $organization, string $planCode, int $seats = 1): Subscription
    {
        return Subscription::create([
            'organization_id' => $organization->id,
            'plan_code' => $planCode,
            'status' => SubscriptionStatus::Trialing,
            'seats' => $seats,
        ]);
    }

    public function activate(Subscription $subscription): Subscription
    {
        return $this->transition($subscription, SubscriptionStatus::Active);
    }

    public function cancel(Subscription $subscription): Subscription
    {
        return $this->transition($subscription, SubscriptionStatus::Cancelled);
    }

    private function transition(Subscription $subscription, SubscriptionStatus $newStatus): Subscription
    {
        $allowed = self::ALLOWED_TRANSITIONS[$subscription->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw InvalidSubscriptionTransitionException::forStatuses($subscription->status, $newStatus);
        }

        $subscription->status = $newStatus;
        $subscription->save();

        return $subscription;
    }
}

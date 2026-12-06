<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;

/**
 * Vidi PriceItemFactory za obrazlozenje zasto je ovo staticki builder preko `Model::create()`, ne
 * Laravel `Model::factory()` — repo nema `HasFactory` ni na jednom modelu i `app/Models/**` je
 * van dosega T1206.
 */
final class SubscriptionFactory
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function new(Organization $organization, array $overrides = []): Subscription
    {
        return Subscription::create([
            'organization_id' => $organization->id,
            'plan_code' => 'starter',
            'status' => SubscriptionStatus::Trialing,
            'seats' => 1,
            ...$overrides,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\InvalidSubscriptionTransitionException;
use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1206: start() uvijek pocinje u `trialing`, activate()/cancel() postuju ALLOWED_TRANSITIONS
 * nad `subscriptions.status` CHECK-om (db/schema.sql sekcija 09).
 */
final class SubscriptionServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private SubscriptionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new SubscriptionService;
    }

    public function test_start_creates_trialing_subscription_with_given_seats(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $subscription = $this->service->start($organization, 'pro-monthly', 3);

        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame('pro-monthly', $subscription->plan_code);
        $this->assertSame(3, $subscription->seats);
        $this->assertSame($organization->id, $subscription->organization_id);
    }

    public function test_start_defaults_to_a_single_seat(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $subscription = $this->service->start($organization, 'starter');

        $this->assertSame(1, $subscription->seats);
    }

    public function test_activate_transitions_trialing_to_active(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $subscription = $this->service->start($organization, 'starter');

        $active = $this->service->activate($subscription);

        $this->assertSame(SubscriptionStatus::Active, $active->status);
    }

    public function test_cancel_transitions_active_to_cancelled(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $subscription = $this->service->start($organization, 'starter');
        $this->service->activate($subscription);

        $cancelled = $this->service->cancel($subscription);

        $this->assertSame(SubscriptionStatus::Cancelled, $cancelled->status);
    }

    public function test_cancelled_subscription_cannot_be_reactivated(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $subscription = $this->service->start($organization, 'starter');
        $this->service->cancel($subscription);

        $this->expectException(InvalidSubscriptionTransitionException::class);

        $this->service->activate($subscription);
    }
}

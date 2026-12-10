<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Models\Organization;

/**
 * Razvoj i testovi (`subscription_billing.driver = fake`, odbijen u produkciji). Webhook je JSON
 * `{id, type, organization_id, plan_code, reference}` potpisan zaglavljem `x-fake-signature`
 * (HMAC-SHA256 tijela sa `subscription_billing.fake.secret`), pa test dokazuje isti tok kao stvarni provajder.
 */
final class FakeSubscriptionGateway implements SubscriptionGateway
{
    public function identifier(): string
    {
        return 'fake';
    }

    public function createCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession
    {
        return new CheckoutSession('https://fake-billing.test/checkout/'.$organization->id.'/'.$planCode, 'fake-session-'.$organization->id);
    }

    public function parseWebhook(string $payload, array $headers): ?SubscriptionEvent
    {
        $configured = config('subscription_billing.fake.secret');
        $secret = is_string($configured) ? $configured : '';
        $expected = hash_hmac('sha256', $payload, $secret);

        if ($secret === '' || ! hash_equals($expected, $headers['x-fake-signature'] ?? '')) {
            throw SubscriptionBillingException::because('invalid_signature');
        }

        $data = json_decode($payload, true);

        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_string($data['type'] ?? null)) {
            return null;
        }

        return new SubscriptionEvent(
            'fake',
            $data['id'],
            $data['type'],
            is_string($data['organization_id'] ?? null) ? $data['organization_id'] : null,
            is_string($data['plan_code'] ?? null) ? $data['plan_code'] : null,
            is_string($data['reference'] ?? null) ? $data['reference'] : null,
        );
    }
}

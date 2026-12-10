<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

/**
 * Bira gateway iz `subscription_billing.driver` (prazno = naplata pretplate iskljucena; `fake` samo van
 * produkcije). Nepoznato = iskljuceno (fail-closed). Test moze predati vlastiti kroz `override()`.
 */
final class SubscriptionGatewaySelector
{
    private ?SubscriptionGateway $override = null;

    public function override(?SubscriptionGateway $gateway): void
    {
        $this->override = $gateway;
    }

    public function enabled(): ?SubscriptionGateway
    {
        if ($this->override !== null) {
            return $this->override;
        }

        $driver = config('subscription_billing.driver');

        return match (is_string($driver) ? $driver : '') {
            'fake' => app()->environment('production') ? null : new FakeSubscriptionGateway,
            'stripe' => $this->stripeConfigured() ? new StripeSubscriptionGateway : null,
            'monri' => new MonriSubscriptionGateway,
            default => null,
        };
    }

    public function byIdentifier(string $provider): ?SubscriptionGateway
    {
        $gateway = $this->enabled();

        return $gateway !== null && $gateway->identifier() === $provider ? $gateway : null;
    }

    private function stripeConfigured(): bool
    {
        return is_string(config('subscription_billing.stripe.secret_key')) && config('subscription_billing.stripe.secret_key') !== ''
            && is_string(config('subscription_billing.stripe.webhook_secret')) && config('subscription_billing.stripe.webhook_secret') !== '';
    }
}

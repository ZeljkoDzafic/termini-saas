<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

/**
 * Bira gateway iz `subscription_billing.driver` (zadano `manual`; prazno = naplata pretplate iskljucena; `fake` samo van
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
            'manual' => (new ManualSubscriptionGateway)->active() ? new ManualSubscriptionGateway : null,
            'fake' => app()->environment('production') ? null : new FakeSubscriptionGateway,
            'stripe' => $this->stripeConfigured() ? new StripeSubscriptionGateway : null,
            'monri' => new MonriSubscriptionGateway,
            default => null,
        };
    }

    public function byIdentifier(string $provider): ?SubscriptionGateway
    {
        $gateway = $this->enabled();

        // `manual` nema webhook (potvrda je rucna): za njega ruta webhooka je 404.
        return $gateway !== null && $gateway->identifier() === $provider && $provider !== 'manual' ? $gateway : null;
    }

    private function stripeConfigured(): bool
    {
        return is_string(config('subscription_billing.stripe.secret_key')) && config('subscription_billing.stripe.secret_key') !== ''
            && is_string(config('subscription_billing.stripe.webhook_secret')) && config('subscription_billing.stripe.webhook_secret') !== '';
    }
}

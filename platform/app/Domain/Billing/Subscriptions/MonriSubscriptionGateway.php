<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Models\Organization;

/**
 * Monri ponavljajuca naplata (`subscription_billing.driver = monri`). NIJE implementirano: Monri
 * tokenizacija kartice i naplata po tokenu (npr. "Monri Subscriptions"/MIT) imaju poseban API i
 * ugovorne uslove koje treba potvrditi iz dokumentacije i kod Monrija prije koda. Do tada checkout baca
 * `not_configured` i nista se ne naplacuje; plan ostaje kako ga je dodijelio admin.
 */
final class MonriSubscriptionGateway implements SubscriptionGateway
{
    public function identifier(): string
    {
        return 'monri';
    }

    public function createCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession
    {
        // TODO(monri-docs): recurring checkout nakon potvrde API-ja i ugovora.
        throw SubscriptionBillingException::because('not_configured');
    }

    public function parseWebhook(string $payload, array $headers): ?SubscriptionEvent
    {
        throw SubscriptionBillingException::because('invalid_signature');
    }
}

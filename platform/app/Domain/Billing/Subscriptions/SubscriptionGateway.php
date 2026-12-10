<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Models\Organization;

/**
 * Naplata pretplate (spec 004 X23): provajder hostuje checkout i ponavljajucu naplatu. Plan se mijenja
 * ISKLJUCIVO nakon potvrdjenog webhooka (parseWebhook verifikuje potpis); povratak browsera sa checkouta
 * nikad ne dodjeljuje plan.
 */
interface SubscriptionGateway
{
    public function identifier(): string;

    /**
     * @throws SubscriptionBillingException kad provajder odbije ili cijena plana nije podesena
     */
    public function createCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession;

    /**
     * Verifikuje potpis i vraca dogadjaj, ili null za dogadjaj koji nas se ne tice.
     *
     * @param  array<string, string>  $headers  zaglavlja malim slovima
     *
     * @throws SubscriptionBillingException kad potpis nije valjan
     */
    public function parseWebhook(string $payload, array $headers): ?SubscriptionEvent;
}

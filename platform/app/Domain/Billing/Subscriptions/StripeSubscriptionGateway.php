<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stripe Checkout (mode=subscription) + webhook. Iza `subscription_billing.driver = stripe`; bez
 * `secret_key`, `webhook_secret` i `prices.<plan>` (Stripe Price ID) nije dostupan. Oblik poziva i potpisa
 * je iz javne Stripe dokumentacije (Checkout Sessions API, `Stripe-Signature: t=..,v1=HMAC-SHA256("t.payload")`);
 * NIJE provjeren naspram zivog naloga: prije produkcije provjeriti verziju API-ja i polja dogadjaja u sandboxu.
 */
final class StripeSubscriptionGateway implements SubscriptionGateway
{
    private const int TOLERANCE_SECONDS = 300;

    public function identifier(): string
    {
        return 'stripe';
    }

    public function createCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $price = config('subscription_billing.stripe.prices.'.$planCode);
        $key = config('subscription_billing.stripe.secret_key');

        if (! is_string($price) || $price === '' || ! is_string($key) || $key === '') {
            throw SubscriptionBillingException::because('not_configured');
        }

        try {
            $response = Http::withToken($key)->asForm()->timeout(15)->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'subscription',
                'line_items' => [['price' => $price, 'quantity' => 1]],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => $organization->id,
                'metadata' => ['organization_id' => $organization->id, 'plan_code' => $planCode],
                'subscription_data' => ['metadata' => ['organization_id' => $organization->id, 'plan_code' => $planCode]],
            ]);
        } catch (Throwable) {
            throw SubscriptionBillingException::because('provider_unreachable');
        }

        $url = $response->json('url');
        $id = $response->json('id');

        if (! $response->successful() || ! is_string($url) || ! is_string($id)) {
            throw SubscriptionBillingException::because('provider_rejected');
        }

        return new CheckoutSession($url, $id);
    }

    public function parseWebhook(string $payload, array $headers): ?SubscriptionEvent
    {
        $secret = config('subscription_billing.stripe.webhook_secret');
        $header = $headers['stripe-signature'] ?? '';

        if (! is_string($secret) || $secret === '' || $header === '') {
            throw SubscriptionBillingException::because('invalid_signature');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');

            if ($k === 't') {
                $timestamp = ctype_digit($v) ? (int) $v : null;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }

        if ($timestamp === null || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            throw SubscriptionBillingException::because('invalid_signature');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        $valid = false;

        foreach ($signatures as $signature) {
            $valid = hash_equals($expected, $signature) || $valid;
        }

        if (! $valid) {
            throw SubscriptionBillingException::because('invalid_signature');
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null)) {
            return null;
        }

        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $object = is_array($data['object'] ?? null) ? $data['object'] : [];

        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $organization = is_string($metadata['organization_id'] ?? null) ? $metadata['organization_id'] : (is_string($object['client_reference_id'] ?? null) ? $object['client_reference_id'] : null);
        $plan = is_string($metadata['plan_code'] ?? null) ? $metadata['plan_code'] : null;

        return match ($event['type']) {
            // Pretplata je placena tek kad je `payment_status = paid` (kartica potvrdjena).
            'checkout.session.completed' => ($object['payment_status'] ?? null) === 'paid' && is_string($object['subscription'] ?? null)
                ? new SubscriptionEvent('stripe', $event['id'], SubscriptionEvent::ACTIVATED, $organization, $plan, $object['subscription'])
                : null,
            'invoice.paid' => is_string($object['subscription'] ?? null)
                ? new SubscriptionEvent('stripe', $event['id'], SubscriptionEvent::RENEWED, null, null, $object['subscription'])
                : null,
            'invoice.payment_failed' => is_string($object['subscription'] ?? null)
                ? new SubscriptionEvent('stripe', $event['id'], SubscriptionEvent::PAYMENT_FAILED, null, null, $object['subscription'])
                : null,
            'customer.subscription.deleted' => is_string($object['id'] ?? null)
                ? new SubscriptionEvent('stripe', $event['id'], SubscriptionEvent::CANCELLED, null, null, $object['id'])
                : null,
            default => null,
        };
    }
}

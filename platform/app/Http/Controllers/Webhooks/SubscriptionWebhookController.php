<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Billing\Subscriptions\SubscriptionBillingException;
use App\Domain\Billing\Subscriptions\SubscriptionBillingService;
use App\Domain\Billing\Subscriptions\SubscriptionGatewaySelector;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * `POST /webhooks/subscriptions/{provider}`: potpisan webhook naplate pretplate. Neautentikovan vanjski
 * zahtjev (zato u api.php, bez CSRF-a): potpis se provjerava PRIJE ikakve izmjene; nepodrzan ili
 * iskljucen provajder je 404; los potpis 400; ostalo 200 (i ponovljeni dogadjaj je 200, ishod samo u logu).
 */
final class SubscriptionWebhookController
{
    public function __invoke(Request $request, string $provider, SubscriptionGatewaySelector $selector, SubscriptionBillingService $billing): Response
    {
        $gateway = $selector->byIdentifier($provider);

        if ($gateway === null) {
            return response('', 404);
        }

        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        try {
            $event = $gateway->parseWebhook($request->getContent(), $headers);
        } catch (SubscriptionBillingException) {
            return response('', 400);
        }

        if ($event !== null) {
            $outcome = $billing->handle($event);
            Log::info('subscription.webhook', ['provider' => $provider, 'outcome' => $outcome, 'type' => $event->type]);
        }

        return response('', 200);
    }
}

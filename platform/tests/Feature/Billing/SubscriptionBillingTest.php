<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Subscriptions\StripeSubscriptionGateway;
use App\Domain\Billing\Subscriptions\SubscriptionBillingException;
use App\Domain\Billing\Subscriptions\SubscriptionBillingService;
use App\Domain\Billing\Subscriptions\SubscriptionEvent;
use App\Domain\Billing\Subscriptions\SubscriptionGatewaySelector;
use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Spec 004 X23: naplata pretplate. Plan se mijenja samo iz potpisanog webhooka; dupli webhook = jedan efekat.
 */
final class SubscriptionBillingTest extends TestCase
{
    use DatabaseTransactions;

    private function org(): Organization
    {
        $org = Organization::create(['legal_name' => 'Sub '.uniqid(), 'public_name' => 'Sub', 'country_code' => 'BA']);
        app(SubscriptionService::class)->startTrial($org, 'start');

        return $org;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function fakeWebhook(array $body, ?string $signature = null): TestResponse
    {
        $payload = json_encode($body, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/subscriptions/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FAKE_SIGNATURE' => $signature ?? hash_hmac('sha256', $payload, 'fake-secret'),
        ], $payload);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['subscription_billing.driver' => 'fake', 'subscription_billing.fake.secret' => 'fake-secret']);
    }

    public function test_disabled_by_default_returns_404_and_no_checkout(): void
    {
        config(['subscription_billing.driver' => null]);

        $this->postJson('/webhooks/subscriptions/fake', [])->assertNotFound();
        $this->assertFalse(app(SubscriptionBillingService::class)->available());
    }

    public function test_plan_changes_only_after_a_verified_webhook_and_duplicates_are_idempotent(): void
    {
        $org = $this->org();
        $checkout = app(SubscriptionBillingService::class)->startCheckout($org, 'pro', 'https://x.test/ok', 'https://x.test/no');
        $this->assertStringContainsString('fake-billing.test', $checkout->url);

        // Checkout sam ne mijenja plan.
        $this->assertSame('start', Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->plan_code);

        $event = ['id' => 'evt_1', 'type' => 'activated', 'organization_id' => $org->id, 'plan_code' => 'pro', 'reference' => 'sub_1'];

        // Los potpis: 400, nista se ne mijenja.
        $this->fakeWebhook($event, 'bad')->assertStatus(400);
        $this->assertSame('start', Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->plan_code);

        $this->fakeWebhook($event)->assertOk();
        $sub = Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole();
        $this->assertSame('pro', $sub->plan_code);
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertSame('sub_1', $sub->provider_reference);

        // Ponovljena isporuka: isti event id = jedan efekat.
        $this->fakeWebhook($event)->assertOk();
        $this->assertSame(1, DB::table('subscription_events')->where('provider_event_id', 'evt_1')->count());
        $this->assertSame('applied', DB::table('subscription_events')->where('provider_event_id', 'evt_1')->value('outcome'));
    }

    public function test_failed_payment_renewal_and_cancellation_follow_the_subscription_lifecycle(): void
    {
        $org = $this->org();
        $this->fakeWebhook(['id' => 'e1', 'type' => 'activated', 'organization_id' => $org->id, 'plan_code' => 'business', 'reference' => 'sub_9'])->assertOk();

        $this->fakeWebhook(['id' => 'e2', 'type' => 'payment_failed', 'reference' => 'sub_9'])->assertOk();
        $this->assertSame(SubscriptionStatus::PastDue, Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->status);

        $this->fakeWebhook(['id' => 'e3', 'type' => 'renewed', 'reference' => 'sub_9'])->assertOk();
        $this->assertSame(SubscriptionStatus::Active, Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->status);

        $this->fakeWebhook(['id' => 'e4', 'type' => 'cancelled', 'reference' => 'sub_9'])->assertOk();
        $sub = Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole();
        $this->assertSame('free', $sub->plan_code);
        $this->assertSame('active', $sub->status->value);
    }

    public function test_unknown_plan_or_organization_is_ignored_and_free_plan_has_no_checkout(): void
    {
        $org = $this->org();

        $this->fakeWebhook(['id' => 'u1', 'type' => 'activated', 'organization_id' => $org->id, 'plan_code' => 'nepostojeci', 'reference' => 's'])->assertOk();
        $this->fakeWebhook(['id' => 'u2', 'type' => 'activated', 'organization_id' => '01a25fbb-0000-7000-8000-000000000000', 'plan_code' => 'pro', 'reference' => 's2'])->assertOk();
        $this->assertSame('start', Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->plan_code);
        $this->assertSame(['ignored', 'ignored'], DB::table('subscription_events')->whereIn('provider_event_id', ['u1', 'u2'])->orderBy('provider_event_id')->pluck('outcome')->map(static fn (mixed $v): string => is_string($v) ? $v : '')->values()->all());

        $this->expectException(SubscriptionBillingException::class);
        app(SubscriptionBillingService::class)->startCheckout($org, 'free', 'a', 'b');
    }

    public function test_stripe_signature_is_verified_and_events_are_mapped(): void
    {
        config(['subscription_billing.stripe.webhook_secret' => 'whsec_test']);
        $gateway = new StripeSubscriptionGateway;
        $payload = json_encode([
            'id' => 'evt_s1', 'type' => 'checkout.session.completed',
            'data' => ['object' => ['payment_status' => 'paid', 'subscription' => 'sub_s', 'client_reference_id' => 'org-1', 'metadata' => ['organization_id' => 'org-1', 'plan_code' => 'pro']]],
        ], JSON_THROW_ON_ERROR);
        $t = time();
        $sig = fn (int $ts, string $secret): string => 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$payload, $secret);

        $event = $gateway->parseWebhook($payload, ['stripe-signature' => $sig($t, 'whsec_test')]);
        $this->assertNotNull($event);
        $this->assertSame(SubscriptionEvent::ACTIVATED, $event->type);
        $this->assertSame('pro', $event->planCode);
        $this->assertSame('sub_s', $event->providerReference);

        foreach ([$sig($t, 'pogresna'), $sig($t - 4000, 'whsec_test'), ''] as $bad) {
            try {
                $gateway->parseWebhook($payload, ['stripe-signature' => $bad]);
                $this->fail('Los potpis mora biti odbijen.');
            } catch (SubscriptionBillingException $e) {
                $this->assertSame('invalid_signature', $e->getMessage());
            }
        }

        // Nije placeno (npr. async metod): nema aktivacije.
        $unpaid = str_replace('"paid"', '"unpaid"', $payload);
        $this->assertNull($gateway->parseWebhook($unpaid, ['stripe-signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$unpaid, 'whsec_test')]));
    }

    public function test_stripe_is_unavailable_without_credentials_and_monri_checkout_is_not_configured(): void
    {
        $selector = new SubscriptionGatewaySelector;

        config(['subscription_billing.driver' => 'stripe', 'subscription_billing.stripe.secret_key' => null, 'subscription_billing.stripe.webhook_secret' => null]);
        $this->assertNull($selector->enabled());

        config(['subscription_billing.driver' => 'monri']);
        $monri = (new SubscriptionGatewaySelector)->enabled();
        $this->assertNotNull($monri);
        $this->expectException(SubscriptionBillingException::class);
        $monri->createCheckout($this->org(), 'pro', 'a', 'b');
    }
}

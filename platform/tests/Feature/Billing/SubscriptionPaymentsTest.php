<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Event\PaymentConfirmed;
use App\Domain\Billing\Subscriptions\ManualSubscriptionGateway;
use App\Domain\Billing\Subscriptions\SubscriptionBillingException;
use App\Domain\Billing\Subscriptions\SubscriptionBillingService;
use App\Domain\Billing\Subscriptions\SubscriptionGatewaySelector;
use App\Domain\Billing\Subscriptions\SubscriptionPaymentService;
use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Filament\Platform\Resources\SubscriptionPayments\Pages\ListSubscriptionPayments;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * PAYMENTS_DRIVER=manual (zadano): interni model uplate pretplate, rucna potvrda platform admina, `payment.confirmed`, fail-closed.
 */
final class SubscriptionPaymentsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'subscription_billing.driver' => 'manual',
            'subscription_billing.manual.bank_account' => 'BA39 1234 5678 9012 3456',
            'subscription_billing.manual.bank_name' => 'Test banka',
            'subscription_billing.manual.due_days' => 7,
        ]);
    }

    private function org(): Organization
    {
        $org = Organization::create(['legal_name' => 'Pay '.uniqid(), 'public_name' => 'Pay', 'country_code' => 'BA']);
        app(SubscriptionService::class)->startTrial($org, 'start');

        return $org;
    }

    private function admin(): User
    {
        return User::query()->create(['email' => 'adm-'.uniqid().'@example.test', 'is_platform_admin' => true]);
    }

    public function test_manual_is_the_default_driver_but_inactive_without_recipient_data(): void
    {
        $this->assertSame('manual', (string) config('subscription_billing.driver'));
        $this->assertNotNull(app(SubscriptionGatewaySelector::class)->enabled());

        config(['subscription_billing.manual.bank_account' => null]);
        $this->assertNull(app(SubscriptionGatewaySelector::class)->enabled(), 'Bez racuna banke nalog se ne izdaje (fail-closed).');
        $this->assertFalse(app(SubscriptionBillingService::class)->available());

        config(['subscription_billing.manual.bank_account' => '[POPUNITI]']);
        $this->assertFalse((new ManualSubscriptionGateway)->active(), 'Placeholder nije podatak.');
    }

    public function test_unknown_driver_activates_nothing(): void
    {
        config(['subscription_billing.driver' => 'paypal']);
        $this->assertNull(app(SubscriptionGatewaySelector::class)->enabled());
    }

    public function test_order_amount_comes_from_pricing_or_env_and_is_never_invented(): void
    {
        $service = app(SubscriptionPaymentService::class);

        [$minor, $currency] = $service->amountFor('pro');
        $this->assertSame(4900, $minor, 'Cijena iz config/pricing.php (49 KM).');
        $this->assertSame('BAM', $currency);

        config(['subscription_billing.amount.pro_minor' => '5000']);
        $this->assertSame(5000, $service->amountFor('pro')[0], 'Env ima prednost.');

        config(['subscription_billing.amount.currency' => 'USD', 'subscription_billing.amount.pro_minor' => null]);
        $this->expectException(SubscriptionBillingException::class);
        $service->amountFor('pro');
    }

    public function test_manual_checkout_creates_one_pending_order_and_does_not_change_the_plan(): void
    {
        $org = $this->org();
        $billing = app(SubscriptionBillingService::class);

        $session = $billing->startCheckout($org, 'pro', 'https://x.test/ok', 'https://x.test/no');
        $this->assertSame('BA39 1234 5678 9012 3456', $session->instructions['account']);
        $this->assertSame('49,00 BAM', $session->instructions['amount']);
        $this->assertSame($session->reference, $session->instructions['reference']);
        $this->assertMatchesRegularExpression('/^\d{10}$/', $session->reference);

        // Ponovni zahtjev vraca isti otvoren nalog.
        $again = $billing->startCheckout($org, 'pro', 'https://x.test/ok', 'https://x.test/no');
        $this->assertSame($session->reference, $again->reference);
        $this->assertSame(1, SubscriptionPayment::withoutTenantScope()->where('organization_id', $org->id)->count());

        // Drugi plan otkazuje stari nalog i izdaje novi; i dalje samo jedan pending.
        $other = $billing->startCheckout($org, 'business', 'https://x.test/ok', 'https://x.test/no');
        $this->assertNotSame($session->reference, $other->reference);
        $this->assertSame(1, SubscriptionPayment::withoutTenantScope()->where('organization_id', $org->id)->where('status', 'pending')->count());
        $this->assertSame(1, SubscriptionPayment::withoutTenantScope()->where('organization_id', $org->id)->where('status', 'cancelled')->count());

        $this->assertSame('start', Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole()->plan_code);
    }

    public function test_only_a_platform_admin_with_a_note_confirms_and_that_activates_the_plan_and_announces(): void
    {
        $org = $this->org();
        $payment = app(SubscriptionPaymentService::class)->openManualOrder($org, 'pro');
        $service = app(SubscriptionPaymentService::class);
        $plain = User::query()->create(['email' => 'u-'.uniqid().'@example.test']);

        try {
            $service->confirmManually($payment, $plain, 'izvod');
            $this->fail('Obican korisnik ne smije potvrditi uplatu.');
        } catch (InvalidArgumentException) {
            $this->assertSame('pending', $payment->refresh()->status);
        }

        try {
            $service->confirmManually($payment, $this->admin(), '   ');
            $this->fail('Napomena je obavezna.');
        } catch (InvalidArgumentException) {
            $this->assertSame('pending', $payment->refresh()->status);
        }

        Event::fake([PaymentConfirmed::class]);
        $admin = $this->admin();
        $service->confirmManually($payment, $admin, 'Izvod 12.12.');

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame($admin->id, $payment->confirmed_by_user_id);
        $this->assertNotNull($payment->paid_at);

        $sub = Subscription::withoutTenantScope()->where('organization_id', $org->id)->sole();
        $this->assertSame('pro', $sub->plan_code);
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertSame('manual', $sub->provider);

        Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $e): bool => $e->paymentId === $payment->id
            && $e->organizationId === $org->id && $e->amountMinor === 4900 && $e->currency === 'BAM' && $e->driver === 'manual'
            && $e->confirmedByUserId === $admin->id);
        app(AuditLogger::class)->flush();
        $this->assertSame(1, DB::table('access_audit_logs')->where('action', 'subscription_payment.confirm_manual')->where('resource_id', $payment->id)->count());

        // Drugi pokusaj potvrde istog naloga nije moguc (nema dvostruke aktivacije).
        $this->expectException(InvalidArgumentException::class);
        $service->confirmManually($payment, $admin, 'ponovo');
    }

    public function test_manual_has_no_webhook_route_and_event_carries_no_secrets(): void
    {
        $this->postJson('/webhooks/subscriptions/manual', [])->assertNotFound();

        $props = array_keys(get_object_vars(new PaymentConfirmed('p', 'o', 'manual', 100, 'BAM', 'r', null)));
        $this->assertSame(['paymentId', 'organizationId', 'driver', 'amountMinor', 'currency', 'referenceNumber', 'confirmedByUserId'], $props);
        $this->assertSame('payment.confirmed', PaymentConfirmed::NAME);
    }

    public function test_provider_confirmed_payments_are_recorded_in_the_same_model_without_an_invented_amount(): void
    {
        config(['subscription_billing.driver' => 'fake', 'subscription_billing.fake.secret' => 'fake-secret']);
        Event::fake([PaymentConfirmed::class]);
        $org = $this->org();

        $payload = json_encode(['id' => 'evt_p1', 'type' => 'activated', 'organization_id' => $org->id, 'plan_code' => 'pro', 'reference' => 'sub_p1'], JSON_THROW_ON_ERROR);
        $call = fn () => $this->call('POST', '/webhooks/subscriptions/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FAKE_SIGNATURE' => hash_hmac('sha256', $payload, 'fake-secret'),
        ], $payload)->assertOk();

        $call();
        $call();

        $rows = SubscriptionPayment::withoutTenantScope()->where('organization_id', $org->id)->get();
        $this->assertCount(1, $rows, 'Duplikat webhooka ne pravi drugu uplatu.');
        $this->assertSame('paid', $rows[0]->status);
        $this->assertNull($rows[0]->amount_minor);
        $this->assertSame('sub_p1', $rows[0]->provider_reference);
        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);
    }

    public function test_rls_isolates_payments_per_tenant_and_is_forced(): void
    {
        $flags = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = 'subscription_payments'");
        $this->assertTrue((bool) $flags->relrowsecurity);
        $this->assertTrue((bool) $flags->relforcerowsecurity);

        $a = $this->org();
        $b = $this->org();
        app(SubscriptionPaymentService::class)->openManualOrder($a, 'pro');
        app(SubscriptionPaymentService::class)->openManualOrder($b, 'pro');

        $role = 'subpay_rls_'.substr(md5(uniqid('', true)), 0, 8);
        DB::statement('CREATE ROLE '.$role.' NOSUPERUSER NOBYPASSRLS');
        DB::statement('GRANT USAGE ON SCHEMA public TO '.$role);
        DB::statement('GRANT ALL ON ALL TABLES IN SCHEMA public TO '.$role);
        DB::statement('SET LOCAL ROLE '.$role);

        DB::statement("SELECT set_config('termini.organization_id', '', true)");
        $this->assertSame(0, (int) DB::scalar('SELECT count(*) FROM subscription_payments'));

        DB::statement("SELECT set_config('termini.organization_id', ?, true)", [$a->id]);
        $this->assertSame([$a->id], array_values(array_unique(array_column(DB::select('SELECT organization_id FROM subscription_payments'), 'organization_id'))));
        $this->assertSame(0, DB::update('UPDATE subscription_payments SET status = ? WHERE organization_id = ?', ['paid', $b->id]));

        DB::statement("SELECT set_config('termini.platform_admin', 'on', true)");
        $this->assertSame(2, (int) DB::scalar('SELECT count(*) FROM subscription_payments'));
    }

    public function test_platform_panel_lists_and_confirms_but_a_plain_user_cannot(): void
    {
        $org = $this->org();
        $payment = app(SubscriptionPaymentService::class)->openManualOrder($org, 'pro');

        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $this->actingAs($this->admin(), 'web');

        Livewire::test(ListSubscriptionPayments::class)
            ->assertCanSeeTableRecords([$payment])
            ->callTableAction('confirm_manual', $payment, ['note' => 'Izvod'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('paid', $payment->refresh()->status);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Gateway\GatewayCallbackResult;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\PriceItemService;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\DepositType;
use App\Http\Controllers\Public\DepositPaymentController;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 004: javna stranica uplate depozita iza `payments.deposit_page_enabled`.
 */
final class DepositPaymentPageTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return array{0: Appointment, 1: AppointmentDeposit, 2: PatientIdentity, 3: array<string, mixed>}
     */
    private function held(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'd-'.Str::lower(Str::random(10))])->save();
        $practice['service']->forceFill(['public' => true, 'deposit_type' => DepositType::Fixed->value, 'deposit_value' => '20'])->save();
        app(PriceItemService::class)->create($practice['organization'], ['name' => 'Cijena', 'price_type' => 'fixed', 'amount_min' => '100', 'service_id' => $practice['service']->id, 'currency' => 'BAM']);
        config([
            'payments.default' => 'monri',
            'payments.gateways.monri' => ['enabled' => true, 'authenticity_token' => 'test-token', 'merchant_key' => 'test-key'],
            'payments.urls.callback_base' => 'https://example.test/webhooks/payments',
        ]);
        app(SubscriptionService::class)->startTrial($practice['organization'], 'pro');
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        $user = User::query()->create(['email' => 'klijent-'.uniqid().'@example.test'])->refresh();
        $patient = PatientIdentity::create(['user_id' => $user->id]);
        $appointment = app(PublicBookingService::class)->book($practice['location'], $practice['service']->refresh(), $this->tomorrowAt('10:00')->utc(), $practice['provider']->id, $patient);
        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->firstOrFail();
        app(TenantContext::class)->forget();

        return [$appointment, $deposit, $patient, $practice];
    }

    public function test_page_is_off_by_default(): void
    {
        [$appointment, $deposit] = $this->held();

        $this->get(DepositPaymentController::linkFor($appointment, $deposit))->assertNotFound();
        $this->get(route('deposit.thanks'))->assertNotFound();
    }

    public function test_page_requires_a_valid_signature(): void
    {
        config(['payments.deposit_page_enabled' => true]);
        [$appointment] = $this->held();

        $this->get(route('deposit.pay', ['organization' => $appointment->organization_id, 'appointment' => $appointment->id]))->assertForbidden();
    }

    public function test_enabled_page_shows_amount_and_provider_form_and_never_confirms_payment(): void
    {
        config(['payments.deposit_page_enabled' => true]);
        [$appointment, $deposit] = $this->held();

        $response = $this->get(DepositPaymentController::linkFor($appointment, $deposit))->assertOk();
        $response->assertSee('20,00 KM');
        $response->assertSee('https://ipgtest.monri.com/v2/form', false);
        $response->assertSee('authenticity_token', false);

        app(TenantContext::class)->set($appointment->organization_id);
        $this->assertSame('pending', $deposit->refresh()->status->value, 'otvaranje stranice ne potvrdjuje uplatu');
        $this->assertSame('held', $appointment->refresh()->status->value);
    }

    public function test_page_shows_paid_state_after_verified_callback_and_unavailable_when_expired(): void
    {
        config(['payments.deposit_page_enabled' => true]);
        [$appointment, $deposit, $patient, $practice] = $this->held();

        $checkout = app(PublicBookingService::class)->depositCheckout($appointment, $patient, 'k@example.test');
        $this->assertNotNull($checkout);
        $link = DepositPaymentController::linkFor($appointment, $deposit);
        app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', $checkout->redirect->providerReference, (string) $checkout->amount, $checkout->currency));

        $this->get($link)->assertOk()->assertSee(__('deposit_page.paid'));

        // Neplacen depozit kome je istekao rok: stranica ne nudi uplatu.
        [$second, $secondDeposit] = $this->held();
        app(TenantContext::class)->set($second->organization_id);
        $secondDeposit->forceFill(['expires_at' => now()->utc()->subHour()])->save();
        app(TenantContext::class)->forget();
        $expired = URL::temporarySignedRoute('deposit.pay', now()->addHour(), ['organization' => $second->organization_id, 'appointment' => $second->id]);
        $this->get($expired)->assertOk()->assertSee(__('deposit_page.unavailable'))->assertDontSee('authenticity_token', false);
        $this->assertNotNull($practice);
    }

    public function test_thanks_page_renders_when_enabled(): void
    {
        config(['payments.deposit_page_enabled' => true]);

        $this->get(route('deposit.thanks'))->assertOk()->assertSee(__('deposit_page.thanks_title'));
    }
}

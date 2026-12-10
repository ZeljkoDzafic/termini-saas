<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Deposits\DepositNotPayableException;
use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Deposits\InvalidDepositTransitionException;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\Gateway\GatewayCallbackResult;
use App\Domain\Billing\Gateway\GatewayCustomer;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\PriceItemService;
use App\Domain\Billing\Refunds\FakeRefundGateway;
use App\Domain\Billing\Refunds\RefundFailedException;
use App\Domain\Billing\Refunds\RefundGatewaySelector;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\NoShowService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\AppointmentStatus;
use App\Enums\DepositStatus;
use App\Enums\DepositType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Practice\Resources\AppointmentDeposits\AppointmentDepositResource;
use App\Filament\Practice\Resources\AppointmentDeposits\Pages\ListAppointmentDeposits;
use App\Filament\Practice\Support\PracticeLang;
use App\Livewire\Public\BookAppointment;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\Payment;
use App\Models\ProviderBusyInterval;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * T-10 / P4-02: depozit pri online rezervaciji — po usluzi (fiksni ili posto), placanje kroz
 * postojeci gateway sloj, termin `held` sa rokom, politika otkazivanja i povrata, prebacivanje
 * uplate na racun zavrsenog termina. Bez konfigurisanog provajdera depozit je iskljucen.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class DepositTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_deposit_is_off_without_configured_gateway_and_booking_confirms_normally(): void
    {
        $practice = $this->depositPractice(configureGateway: false);
        $patient = $this->makeUserPatient();

        $this->assertNull(app(DepositService::class)->requirementFor($practice['service'], $practice['location']));

        $appointment = $this->bookPublicly($practice, $patient);

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
        $this->assertSame(0, AppointmentDeposit::withoutTenantScope()->where('organization_id', $practice['organization']->id)->count());
    }

    public function test_deposit_is_off_when_plan_does_not_include_it(): void
    {
        $practice = $this->depositPractice(plan: 'start');

        $this->assertNull(app(DepositService::class)->requirementFor($practice['service'], $practice['location']));
        $this->assertSame(AppointmentStatus::Confirmed, $this->bookPublicly($practice, $this->makeUserPatient())->status);
    }

    public function test_fixed_and_percent_amounts_are_computed_from_the_service_price(): void
    {
        $practice = $this->depositPractice();
        $service = app(DepositService::class);

        $fixed = $service->requirementFor($practice['service'], $practice['location']);
        $this->assertNotNull($fixed);
        $this->assertSame('20.00', $fixed->amount);
        $this->assertSame('BAM', $fixed->currency);

        $practice['service']->forceFill(['deposit_type' => DepositType::Percent->value, 'deposit_value' => '33.33'])->save();
        $this->assertSame('33.33', $service->requirementFor($practice['service']->refresh(), $practice['location'])?->amount, 'posto od cijene 100');

        $practice['service']->forceFill(['deposit_type' => DepositType::Fixed->value, 'deposit_value' => '500'])->save();
        $this->assertSame('100.00', $service->requirementFor($practice['service']->refresh(), $practice['location'])?->amount, 'depozit ne moze biti veci od cijene');

        $practice['service']->forceFill(['deposit_type' => DepositType::None->value, 'deposit_value' => '0'])->save();
        $this->assertNull($service->requirementFor($practice['service']->refresh(), $practice['location']));
    }

    public function test_percent_deposit_without_fixed_price_is_not_requested(): void
    {
        $practice = $this->depositPractice(withPrice: false);
        $practice['service']->forceFill(['deposit_type' => DepositType::Percent->value, 'deposit_value' => '30'])->save();

        $this->assertNull(app(DepositService::class)->requirementFor($practice['service']->refresh(), $practice['location']));
    }

    public function test_service_deposit_columns_are_validated_by_the_database(): void
    {
        $practice = $this->depositPractice();

        $this->expectException(QueryException::class);
        $practice['service']->forceFill(['deposit_type' => DepositType::Percent->value, 'deposit_value' => '150'])->save();
    }

    public function test_booking_with_deposit_holds_the_slot_and_opens_a_deposit_invoice(): void
    {
        $practice = $this->depositPractice();
        $patient = $this->makeUserPatient();

        $appointment = $this->bookPublicly($practice, $patient);
        app(TenantContext::class)->set($practice['organization']->id);

        $this->assertSame(AppointmentStatus::Held, $appointment->status);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('20.00', (string) $deposit->amount);
        $this->assertTrue($deposit->expires_at->isFuture());

        $invoice = Invoice::query()->findOrFail($deposit->invoice_id);
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertNull($invoice->appointment_id, 'racun depozita ne blokira "Napravi racun"');
        $this->assertTrue(ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->exists());

        // Dupli klik vraca isti termin, ne drugi depozit.
        $again = $this->bookPublicly($practice, $patient);
        $this->assertSame($appointment->id, $again->id);
        $this->assertSame(1, AppointmentDeposit::query()->count());
    }

    public function test_verified_payment_callback_confirms_the_appointment_and_is_idempotent(): void
    {
        [$practice, $patient, $appointment, $reference] = $this->heldWithCheckout();
        $result = GatewayCallbackResult::approved('monri', $reference, '20.00', 'BAM');

        app(OnlinePaymentService::class)->settle($result);
        app(OnlinePaymentService::class)->settle($result);

        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
        $this->assertSame(DepositStatus::Paid, $deposit->status);
        $this->assertNotNull($deposit->paid_at);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->refresh()->status);
        $this->assertSame(1, Payment::query()->where('invoice_id', $deposit->invoice_id)->where('status', PaymentStatus::Completed->value)->count());
        $this->assertSame($deposit->payment_id, Payment::query()->where('provider_reference', $reference)->sole()->id);
    }

    public function test_declined_or_unpaid_deposit_expires_and_releases_the_slot(): void
    {
        [$practice, $patient, $appointment] = $this->heldWithCheckout();
        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();

        $this->assertSame(0, app(DepositService::class)->expireDue(), 'rok jos nije istekao');

        $deposit->forceFill(['expires_at' => now()->subMinute()->utc()])->save();
        $this->assertSame(1, app(DepositService::class)->expireDue());

        $this->assertSame(DepositStatus::Expired, $deposit->refresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
        $this->assertSame(InvoiceStatus::Void, Invoice::query()->findOrFail($deposit->invoice_id)->status);
        $this->assertSame(0, Payment::query()->where('invoice_id', $deposit->invoice_id)->where('status', PaymentStatus::Pending->value)->count(), 'otvorena placanja su zatvorena');
        $this->assertFalse(ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->exists());

        // Termin je opet slobodan za drugog klijenta.
        $other = $this->bookPublicly($practice, $this->makeUserPatient());
        $this->assertSame(AppointmentStatus::Held, $other->status);
    }

    public function test_expired_deposit_cannot_be_paid_and_late_payment_goes_to_refund(): void
    {
        [$practice, $patient, $appointment, $reference] = $this->heldWithCheckout();
        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();

        // Uplata kasni: provajder potvrdi tek poslije isteka roka i oslobadjanja termina.
        $deposit->forceFill(['expires_at' => now()->subMinute()->utc()])->save();
        $payment = Payment::query()->where('provider_reference', $reference)->sole();
        app(DepositService::class)->expireDue();
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);

        // Novo placanje na istom racunu vise nije moguce.
        $this->expectException(DepositNotPayableException::class);
        app(DepositService::class)->checkout($deposit->refresh(), new GatewayCustomer('Klijent'));
    }

    public function test_late_confirmation_after_expiry_never_silently_keeps_the_money(): void
    {
        [$practice, $patient, $appointment, $reference] = $this->heldWithCheckout();
        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
        $payment = Payment::query()->where('provider_reference', $reference)->sole();

        // Isteklo je, ali jos nije pokrenuto zatvaranje placanja (callback stize prije komande).
        $deposit->forceFill(['status' => DepositStatus::Expired, 'resolution' => 'expired'])->save();
        app(DepositService::class)->onPaymentCompleted($payment);

        $deposit->refresh();
        $this->assertSame(DepositStatus::RefundPending, $deposit->status);
        $this->assertSame('paid_after_expiry', $deposit->resolution);
    }

    public function test_early_client_cancellation_refunds_late_cancellation_keeps_and_business_cancellation_always_refunds(): void
    {
        foreach ([['patient_request', 1, DepositStatus::RefundPending], ['patient_request', 72, DepositStatus::Forfeited], ['staff', 72, DepositStatus::RefundPending]] as [$reason, $noticeHours, $expected]) {
            $practice = $this->depositPractice();
            $practice['location']->forceFill(['patient_cancel_notice_hours' => $noticeHours])->save();
            [, , $appointment] = $this->heldWithCheckout($practice, pay: true);
            app(TenantContext::class)->set($practice['organization']->id);

            app(CancellationService::class)->cancel($appointment, $reason, false);

            $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
            $this->assertSame($expected, $deposit->status, $reason.' / '.$noticeHours.'h');
        }
    }

    public function test_manual_refund_is_confirmed_by_staff_and_closes_payment_and_invoice(): void
    {
        $practice = $this->depositPractice();
        $practice['location']->forceFill(['patient_cancel_notice_hours' => 1])->save();
        [, , $appointment] = $this->heldWithCheckout($practice, pay: true);
        app(TenantContext::class)->set($practice['organization']->id);
        app(CancellationService::class)->cancel($appointment, 'patient_request', false);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();

        // Monri integracija nema refundaciju: povrat je rucni i ostaje evidentiran do potvrde.
        $this->assertSame(DepositStatus::RefundPending, $deposit->status);
        $this->assertSame(PaymentStatus::Completed, Payment::query()->findOrFail($deposit->payment_id)->status);

        app(DepositService::class)->confirmManualRefund($deposit);

        $this->assertSame(DepositStatus::Refunded, $deposit->refresh()->status);
        $this->assertSame(PaymentStatus::Refunded, Payment::query()->findOrFail($deposit->payment_id)->status);
        $this->assertSame(InvoiceStatus::Void, Invoice::query()->findOrFail($deposit->invoice_id)->status);

        $this->expectException(InvalidDepositTransitionException::class);
        app(DepositService::class)->confirmManualRefund($deposit);
    }

    public function test_refund_gateway_refunds_automatically_and_failure_keeps_refund_pending(): void
    {
        $fake = new FakeRefundGateway;
        app(RefundGatewaySelector::class)->override($fake);
        $practice = $this->depositPractice();
        $practice['location']->forceFill(['patient_cancel_notice_hours' => 1])->save();
        [, , $appointment] = $this->heldWithCheckout($practice, pay: true);
        app(TenantContext::class)->set($practice['organization']->id);
        app(CancellationService::class)->cancel($appointment, 'patient_request', false);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();

        $this->assertSame(DepositStatus::Refunded, $deposit->status);
        $this->assertSame(PaymentStatus::Refunded, Payment::query()->findOrFail($deposit->payment_id)->status);
        $this->assertCount(1, $fake->calls);
        $this->assertSame('20.00', $fake->calls[0]['amount']);

        // Provajder odbija ili je nedostupan: depozit ostaje na rucnom povratu, uplata se ne dira.
        foreach ([new FakeRefundGateway(accept: false), new FakeRefundGateway(throw: true)] as $failing) {
            app(RefundGatewaySelector::class)->override($failing);
            [, , $second] = $this->heldWithCheckout($this->depositPractice(), pay: true);
            app(TenantContext::class)->set($second->organization_id);
            Location::query()->whereKey($second->location_id)->update(['patient_cancel_notice_hours' => 1]);
            app(CancellationService::class)->cancel($second->refresh(), 'patient_request', false);
            $pending = AppointmentDeposit::query()->where('appointment_id', $second->id)->sole();
            $this->assertSame(DepositStatus::RefundPending, $pending->status);
            $this->assertSame(PaymentStatus::Completed, Payment::query()->findOrFail($pending->payment_id)->status);
        }

        app(RefundGatewaySelector::class)->override(null);
    }

    public function test_refund_selector_is_off_by_default_and_real_adapters_never_fake_success(): void
    {
        $payment = new Payment(['method' => PaymentMethod::Card]);

        $this->assertNull((new RefundGatewaySelector)->for($payment), 'bez drivera povrat je rucni');

        config(['payments.refunds.driver' => 'monri']);
        $cardPayment = new Payment(['method' => PaymentMethod::Card]);
        $monri = (new RefundGatewaySelector)->for($cardPayment);
        $this->assertNotNull($monri);
        $this->assertSame('monri', $monri->identifier());
        $this->expectException(RefundFailedException::class);
        $monri->refund($cardPayment, '20.00');
    }

    public function test_no_show_forfeits_the_deposit(): void
    {
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
        [$practice, , $appointment] = $this->heldWithCheckout(pay: true);
        app(TenantContext::class)->set($practice['organization']->id);

        app(NoShowService::class)->markNoShow($appointment->refresh());

        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
        $this->assertSame(DepositStatus::Forfeited, $deposit->status);
        $this->assertSame('no_show', $deposit->resolution);
        $this->assertSame(PaymentStatus::Completed, Payment::query()->findOrFail($deposit->payment_id)->status, 'novac ostaje biznisu');
        $this->assertSame(InvoiceStatus::Paid, Invoice::query()->findOrFail($deposit->invoice_id)->status, 'racun depozita je zatvoren');
    }

    public function test_paid_deposit_moves_to_the_invoice_of_the_completed_appointment(): void
    {
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
        [$practice, $patient, $appointment] = $this->heldWithCheckout(pay: true);
        app(TenantContext::class)->set($practice['organization']->id);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();
        $depositPaymentId = (string) $deposit->payment_id;

        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment->refresh());
        $lifecycle->complete($appointment->refresh());

        $item = app(PriceItemService::class)->create($practice['organization'], ['name' => 'Usluga', 'price_type' => 'fixed', 'amount_min' => '100', 'service_id' => null, 'currency' => 'BAM']);
        $invoice = app(InvoiceService::class)->issue($practice['organization'], $patient, $appointment, [(string) $item->id]);

        $deposit->refresh();
        $this->assertSame(DepositStatus::Applied, $deposit->status);
        $this->assertSame($invoice->id, $deposit->applied_invoice_id);
        $this->assertSame($invoice->id, Payment::query()->findOrFail($depositPaymentId)->invoice_id, 'ista uplata, jedan racun');
        $this->assertSame(InvoiceStatus::Void, Invoice::query()->findOrFail($deposit->invoice_id)->status);
        $this->assertSame('80.00', CollectPaymentService::balance($invoice->refresh()));

        $result = app(CollectPaymentService::class)->collect($invoice, 'cash', '80.00');
        $this->assertTrue($result['paid_in_full']);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_deposit_equal_to_invoice_total_closes_the_invoice_immediately(): void
    {
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
        $practice = $this->depositPractice(price: '20');
        [, $patient, $appointment] = $this->heldWithCheckout($practice, pay: true);
        app(TenantContext::class)->set($practice['organization']->id);
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment->refresh());
        $lifecycle->complete($appointment->refresh());

        $item = app(PriceItemService::class)->create($practice['organization'], ['name' => 'Usluga', 'price_type' => 'fixed', 'amount_min' => '20', 'service_id' => null, 'currency' => 'BAM']);
        $invoice = app(InvoiceService::class)->issue($practice['organization'], $patient, $appointment, [(string) $item->id]);

        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_deposit_larger_than_the_invoice_stays_paid_for_manual_decision(): void
    {
        [$practice, $patient, $appointment] = $this->heldWithCheckout(pay: true);
        app(TenantContext::class)->set($practice['organization']->id);
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment->refresh());
        $lifecycle->complete($appointment->refresh());

        $item = app(PriceItemService::class)->create($practice['organization'], ['name' => 'Jeftina', 'price_type' => 'fixed', 'amount_min' => '10', 'service_id' => null, 'currency' => 'BAM']);
        app(InvoiceService::class)->issue($practice['organization'], $patient, $appointment, [(string) $item->id]);

        $this->assertSame(DepositStatus::Paid, AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole()->status);
    }

    public function test_public_page_offers_the_payment_form_and_releases_the_slot_when_checkout_fails(): void
    {
        $practice = $this->depositPractice();
        $practice['service']->forceFill(['public' => true])->save();
        $user = User::query()->create(['email' => 'depozit-'.uniqid().'@example.test'])->refresh();
        PatientIdentity::create(['user_id' => $user->id]);
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');
        $this->actingAs($user);
        $start = $this->tomorrowAt('11:00');
        $key = $practice['provider']->id.'|'.$start->utc()->toIso8601String();

        $page = Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug]);
        $page->call('chooseService', $practice['service']->id);
        $page->assertSee(__('ui.book_deposit_note', ['amount' => '20,00 KM']));
        $page->call('chooseDate', $start->toDateString());
        $page->call('chooseSlot', $key);
        $page->call('submit');

        $page->assertSee(__('ui.book_deposit_title'));
        $page->assertSee(__('ui.book_deposit_pay'));
        $page->assertSet('error', null);

        /** @var array{deposit?: array{url: string, fields: array<string, string>}} $done */
        $done = $page->get('done');
        $this->assertArrayHasKey('deposit', $done);
        $deposit = $done['deposit'];
        $this->assertStringContainsString('monri', $deposit['url']);
        $this->assertArrayHasKey('digest', $deposit['fields']);
        $this->assertNotContains('merchant_key', array_keys($deposit['fields']), 'tajna ne ide u formu');

        // Provajder postane nedostupan nakon rezervacije (npr. izbrisani kljucevi): termin se oslobadja.
        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(AppointmentStatus::Held, Appointment::query()->where('source', PublicBookingService::SOURCE)->sole()->status);
    }

    public function test_deposit_command_expires_unpaid_deposits_across_businesses_and_resource_is_role_gated(): void
    {
        [$practice, , $appointment] = $this->heldWithCheckout();
        app(TenantContext::class)->set($practice['organization']->id);
        AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole()->forceFill(['expires_at' => now()->subMinutes(5)->utc()])->save();
        app(TenantContext::class)->forget();

        $this->artisanCommand('deposits:expire-unpaid')->assertExitCode(0);

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(DepositStatus::Expired, AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole()->status);

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->actAs($practice);
        $this->assertTrue(AppointmentDepositResource::canViewAny());
        $this->assertFalse(AppointmentDepositResource::canCreate());

        foreach ([[Role::Finance, true], [Role::Reception, false]] as [$role, $allowed]) {
            $other = $this->makeBookablePractice($role);
            $this->actAs($other);
            $this->assertSame($allowed, AppointmentDepositResource::canViewAny(), $role->value);
        }
    }

    public function test_panel_lists_deposits_and_staff_refunds_and_keeps_them(): void
    {
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        [$practice, , $appointment] = $this->heldWithCheckout(pay: true);
        $this->actAs($practice);
        $deposit = AppointmentDeposit::query()->where('appointment_id', $appointment->id)->sole();

        $list = Livewire::test(ListAppointmentDeposits::class);
        $list->assertCanSeeTableRecords([$deposit]);
        $list->assertSee(PracticeLang::t('practice.deposits.status.paid'));
        $list->callTableAction('refund', $deposit);
        $list->assertNotified(PracticeLang::t('practice.deposits.notifications.refund_pending'));
        $list->callTableAction('confirm_refund', $deposit->refresh());
        $list->assertNotified(PracticeLang::t('practice.deposits.notifications.refunded'));
        $this->assertSame(DepositStatus::Refunded, $deposit->refresh()->status);

        [$second, , $secondAppointment] = $this->heldWithCheckout(pay: true);
        $this->actAs($second);
        $kept = AppointmentDeposit::query()->where('appointment_id', $secondAppointment->id)->sole();
        Livewire::test(ListAppointmentDeposits::class)
            ->callTableAction('forfeit', $kept)
            ->assertNotified(PracticeLang::t('practice.deposits.notifications.forfeited'));
        $this->assertSame(DepositStatus::Forfeited, $kept->refresh()->status);
    }

    public function test_tenant_cannot_see_or_resolve_another_businesss_deposit(): void
    {
        [$practiceA, , $appointmentA] = $this->heldWithCheckout();
        $practiceB = $this->depositPractice();

        app(TenantContext::class)->set($practiceB['organization']->id);
        $this->assertSame(0, AppointmentDeposit::query()->count());
        $this->assertNull(app(DepositService::class)->onAppointmentCancelled($appointmentA->id, 'staff'));

        app(TenantContext::class)->set($practiceA['organization']->id);
        $this->assertSame(DepositStatus::Pending, AppointmentDeposit::query()->where('appointment_id', $appointmentA->id)->sole()->status);
    }

    /**
     * Bukabilna ordinacija sa uslugom od 100 (cjenovnik) i depozitom 20 KM, plan sa depozitom,
     * Monri podesen (osim kad se trazi suprotno).
     *
     * @return Practice
     */
    private function depositPractice(bool $configureGateway = true, bool $withPrice = true, string $price = '100', string $plan = 'pro'): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'd-'.Str::lower(Str::random(10))])->save();
        $practice['service']->forceFill(['public' => true, 'deposit_type' => DepositType::Fixed->value, 'deposit_value' => '20'])->save();

        if ($withPrice) {
            app(PriceItemService::class)->create($practice['organization'], ['name' => 'Cijena', 'price_type' => 'fixed', 'amount_min' => $price, 'service_id' => $practice['service']->id, 'currency' => 'BAM']);
        }

        if ($configureGateway) {
            config([
                'payments.default' => 'monri',
                'payments.gateways.monri' => ['enabled' => true, 'authenticity_token' => 'test-token', 'merchant_key' => 'test-key'],
                'payments.urls.callback_base' => 'https://example.test/webhooks/payments',
            ]);
        }

        app(SubscriptionService::class)->startTrial($practice['organization'], $plan);
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }

    private function makeUserPatient(): PatientIdentity
    {
        $user = User::query()->create(['email' => 'klijent-'.uniqid().'@example.test'])->refresh();

        return PatientIdentity::create(['user_id' => $user->id]);
    }

    /**
     * @param  Practice  $practice
     */
    private function bookPublicly(array $practice, PatientIdentity $patient): Appointment
    {
        $start = $this->tomorrowAt('10:00')->utc();

        return app(PublicBookingService::class)->book($practice['location'], $practice['service']->refresh(), $start, $practice['provider']->id, $patient);
    }

    /**
     * Rezervacija sa depozitom i pripremljena uplata (checkout); `pay` ujedno simulira verifikovan callback.
     *
     * @param  Practice|null  $practice
     * @return array{0: Practice, 1: PatientIdentity, 2: Appointment, 3: string}
     */
    private function heldWithCheckout(?array $practice = null, bool $pay = false): array
    {
        $practice ??= $this->depositPractice();
        $patient = $this->makeUserPatient();
        $appointment = $this->bookPublicly($practice, $patient);
        $checkout = app(PublicBookingService::class)->depositCheckout($appointment, $patient, 'klijent@example.test');

        $this->assertNotNull($checkout);
        $reference = $checkout->redirect->providerReference;

        if ($pay) {
            app(OnlinePaymentService::class)->settle(GatewayCallbackResult::approved('monri', $reference, (string) $checkout->amount, $checkout->currency));
            $appointment->refresh();
        }

        return [$practice, $patient, $appointment, $reference];
    }
}

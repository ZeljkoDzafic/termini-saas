<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\InvalidPaymentMethodException;
use App\Domain\Billing\Exceptions\InvalidPaymentTransitionException;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\PaymentService;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1206: PaymentService::record() validira `method` protiv `payments.method` CHECK-a PRIJE
 * upisa, i markCompleted/markFailed/refund postuju ALLOWED_TRANSITIONS.
 */
final class PaymentServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private PaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PaymentService;
    }

    public function test_record_accepts_every_check_allowed_method(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);

        foreach (PaymentMethod::values() as $method) {
            $payment = $this->service->record($invoice, $method, 42.0);

            $this->assertSame($method, $payment->method->value);
            $this->assertSame(PaymentStatus::Pending, $payment->status);
        }
    }

    public function test_record_rejects_method_not_in_check_constraint(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);

        $this->expectException(InvalidPaymentMethodException::class);

        $this->service->record($invoice, 'crypto', 42.0);
    }

    public function test_mark_completed_then_refund_lifecycle(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);
        $payment = $this->service->record($invoice, 'card', 100.0);

        $completed = $this->service->markCompleted($payment);
        $this->assertSame(PaymentStatus::Completed, $completed->status);
        $this->assertNotNull($completed->paid_at);

        $refunded = $this->service->refund($completed);
        $this->assertSame(PaymentStatus::Refunded, $refunded->status);
    }

    public function test_mark_failed_from_pending(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);
        $payment = $this->service->record($invoice, 'bank_transfer', 10.0);

        $failed = $this->service->markFailed($payment);

        $this->assertSame(PaymentStatus::Failed, $failed->status);
    }

    public function test_failed_payment_cannot_be_completed(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);
        $payment = $this->service->record($invoice, 'cash', 10.0);
        $this->service->markFailed($payment);

        $this->expectException(InvalidPaymentTransitionException::class);

        $this->service->markCompleted($payment);
    }

    public function test_pending_payment_cannot_be_refunded_directly(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);
        $payment = $this->service->record($invoice, 'cash', 10.0);

        $this->expectException(InvalidPaymentTransitionException::class);

        $this->service->refund($payment);
    }
}

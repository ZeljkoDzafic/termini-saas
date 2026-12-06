<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\IndeterminatePriceItemException;
use App\Domain\Billing\Exceptions\InvalidInvoiceTransitionException;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Enums\InvoiceStatus;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PriceItemFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1206: issue/markPaid/void ciklus fakture, ukljucujuci da nevalidan prelaz (npr. `void` ->
 * `paid`) baca InvalidInvoiceTransitionException, i da total_amount ispravno zbraja SAMO `fixed`
 * stavke cjenovnika (schema nema invoice_line_items — vidi InvoiceService klasni komentar).
 */
final class InvoiceServiceTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private InvoiceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new InvoiceService(new NullFiscalizationAdapter);
    }

    public function test_issue_creates_an_issued_invoice_with_summed_total(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        $priceItemA = PriceItemFactory::new($organization, ['amount_min' => '40.00']);
        $priceItemB = PriceItemFactory::new($organization, ['amount_min' => '25.50']);

        $invoice = $this->service->issue($organization, $patient, null, [$priceItemA->id, $priceItemB->id]);

        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame('65.50', $invoice->total_amount);
        $this->assertNotNull($invoice->issued_at);
        $this->assertSame($organization->id, $invoice->organization_id);
        $this->assertSame($patient->id, $invoice->patient_identity_id);
    }

    public function test_issue_with_no_line_items_produces_zero_total(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        $invoice = $this->service->issue($organization, $patient, null, []);

        $this->assertSame('0.00', $invoice->total_amount);
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
    }

    public function test_issue_rejects_range_price_item_because_amount_is_not_determinate(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        $rangeItem = PriceItemFactory::new($organization, [
            'price_type' => 'range',
            'amount_min' => '50.00',
            'amount_max' => '150.00',
        ]);

        $this->expectException(IndeterminatePriceItemException::class);

        $this->service->issue($organization, $patient, null, [$rangeItem->id]);
    }

    public function test_issue_rejects_estimate_after_exam_price_item(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        $estimateItem = PriceItemFactory::new($organization, [
            'price_type' => 'estimate_after_exam',
            'amount_min' => null,
            'amount_max' => null,
        ]);

        $this->expectException(IndeterminatePriceItemException::class);

        $this->service->issue($organization, $patient, null, [$estimateItem->id]);
    }

    public function test_mark_paid_transitions_issued_invoice_to_paid(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = $this->service->issue($organization, $patient, null, []);

        $paid = $this->service->markPaid($invoice);

        $this->assertSame(InvoiceStatus::Paid, $paid->status);
        $this->assertSame(InvoiceStatus::Paid, $paid->fresh()?->status);
    }

    public function test_void_transitions_issued_invoice_to_void(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = $this->service->issue($organization, $patient, null, []);

        $voided = $this->service->void($invoice);

        $this->assertSame(InvoiceStatus::Void, $voided->status);
    }

    public function test_voided_invoice_cannot_be_marked_paid(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = $this->service->issue($organization, $patient, null, []);
        $this->service->void($invoice);

        $this->expectException(InvalidInvoiceTransitionException::class);

        $this->service->markPaid($invoice);
    }

    public function test_paid_invoice_cannot_be_voided(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = $this->service->issue($organization, $patient, null, []);
        $this->service->markPaid($invoice);

        $this->expectException(InvalidInvoiceTransitionException::class);

        $this->service->void($invoice);
    }
}

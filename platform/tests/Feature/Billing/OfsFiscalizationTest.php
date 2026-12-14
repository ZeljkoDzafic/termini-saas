<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Fiscalization\Ofs\FiscalAdvanceGuard;
use App\Domain\Billing\Fiscalization\Ofs\FiscalItemCodes;
use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxProcessor;
use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxService;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\PaymentService;
use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Jobs\ProcessFiscalOutbox;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\FiscalItemCode;
use App\Models\FiscalOutbox;
use App\Models\FiscalReceipt;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PriceItem;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\TimeRange;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalOperatingMode;
use App\Support\Fiscal\FiscalTransport;
use App\Support\Fiscal\FiscalUrl;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Factories\PriceItemFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\Feature\Billing\Support\FakeOfsDevice;
use Tests\TestCase;

/**
 * OFS (Republika Srpska): outbox tok, ishodi i greske. Bez mreze: lazni uredjaj prema javnoj
 * dokumentaciji (FakeOfsDevice). NIKAD provjereno na stvarnom uredjaju ni sandboxu.
 */
final class OfsFiscalizationTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private const string CLINICAL_NAME = 'Konsultacija - privatna napomena klijenta';

    private FakeOfsDevice $device;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Cache::flush();
        config(['fiscalization.jurisdictions.ba-srp.enabled' => true]);

        $this->device = new FakeOfsDevice;
        $this->device->install();

        $this->organization = $this->makeOrganization(['country_code' => 'BA', 'subdivision_code' => 'BA-SRP']);
        app(TenantContext::class)->set($this->organization->id);
    }

    // ---------------------------------------------------------------- uspjeh

    public function test_successful_sale_is_sent_through_the_outbox_and_stored(): void
    {
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);

        // Naplata ne zove uredjaj: samo upisuje red (posao se dispecuje poslije commit-a).
        $this->assertSame([], $this->device->paths);
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status, 'required: ceka fiskalizaciju');

        $this->processAll();

        $this->assertSame(
            ['GET /api/attention', 'GET /api/status', 'POST /api/invoices'],
            $this->device->paths,
        );

        $post = $this->device->posts[0];
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $post['request_id']);
        /** @var array<string, mixed> $body */
        $body = $post['body'];
        /** @var array<string, mixed> $req */
        $req = $body['invoiceRequest'];
        $this->assertSame('Normal', $req['invoiceType']);
        $this->assertSame('Sale', $req['transactionType']);
        $this->assertEquals([['amount' => 180.0, 'paymentType' => 'Cash']], $req['payment']);
        $this->assertFalse($body['print']);
        $this->assertTrue($body['renderReceiptImage']);
        $this->assertSame('Slip', $body['receiptLayout']);
        $this->assertSame('Png', $body['receiptImageFormat']);

        $fresh = $this->fresh($invoice);
        $this->assertSame(InvoiceStatus::Paid, $fresh->status);
        $this->assertSame('TESTDEVI-TESTDEVI-101', $fresh->fiscal_receipt_number);
        $this->assertSame('ba-srp', $fresh->fiscal_jurisdiction?->value);

        $receipt = $this->receipts($invoice)[0];
        $this->assertSame('TESTDEVI-TESTDEVI-101', $receipt->fiscal_number);
        $this->assertSame('SIGNATURE-BASE64', $receipt->signature);
        $this->assertStringContainsString('TEST101', (string) $receipt->verification_url);
        $this->assertSame('QR-BASE64', $receipt->qr_code);
        $this->assertSame('F', $receipt->tax_items[0]['label']);
        $this->assertSame('UE5HLUlNQUdF', $receipt->image);
        $this->assertNotNull($receipt->issued_at);
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);

        // journal se nikad ne cuva.
        $this->assertStringNotContainsString('JOURNAL-MUST-NEVER-BE-STORED', (string) json_encode(DB::table('fiscal_receipts')->get()));
    }

    public function test_queue_job_processes_the_outbox_row(): void
    {
        // Dispecovanje je afterCommit (zahtjev je u transakciji, ResolveTenant), pa se u testu
        // unutar transakcije ne okida; ovdje se provjerava sam posao (handle) nad redom.
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $entry = $this->outbox($invoice);

        (new ProcessFiscalOutbox($entry->id, $entry->organization_id))->handle(app(FiscalOutboxProcessor::class));

        $this->assertSame(InvoiceStatus::Paid, $this->fresh($invoice)->status);
        $this->assertCount(1, $this->device->posts);
    }

    public function test_optional_mode_does_not_hold_the_payment_while_the_device_is_down(): void
    {
        $this->device->reachable = false;
        $invoice = $this->paidInvoice(FiscalOperatingMode::Optional);

        $this->assertSame(InvoiceStatus::Paid, $this->fresh($invoice)->status);
        $this->processAll();

        $this->assertSame(FiscalOutbox::PENDING, $this->outbox($invoice)->status);
        $this->assertSame('unreachable', $this->outbox($invoice)->last_error_class);
        $this->assertNull($this->fresh($invoice)->fiscal_receipt_number);

        $this->device->reachable = true;
        $this->travel(10)->minutes();
        $this->processAll();

        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertSame('TESTDEVI-TESTDEVI-101', $this->fresh($invoice)->fiscal_receipt_number);
    }

    // ------------------------------------------------------------- fail-closed

    public function test_nothing_is_sent_while_the_platform_switch_is_off(): void
    {
        config(['fiscalization.jurisdictions.ba-srp.enabled' => false]);
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);

        $this->processAll();
        $this->artisanCommand('fiscal:process')->expectsOutputToContain('enabled=false')->assertSuccessful();

        $this->assertSame([], $this->device->paths);
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status);
        $this->assertSame('disabled', $this->outbox($invoice)->last_error_class);
        $this->assertSame(FiscalOutbox::PENDING, $this->outbox($invoice)->status);
    }

    public function test_required_mode_keeps_the_invoice_unissued_while_the_device_is_unavailable(): void
    {
        $this->device->reachable = false;
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status);
        $this->assertTrue(CollectPaymentService::awaitsFiscalization($this->fresh($invoice)));
        $this->assertSame(['GET /api/attention'], $this->device->paths, 'nista osim preflight-a nije poslato');
        $this->assertCount(0, $this->device->posts);
        $state = FiscalSetting::withoutTenantScope()->where('organization_id', $this->organization->id)->sole()->device_state;
        $this->assertSame('unreachable', $state['problem'] ?? null);
    }

    public function test_secure_element_missing_and_pin_required_block_sending_and_pin_is_never_entered(): void
    {
        foreach ([['1300', 'secure_element_missing'], ['1500', 'pin_required']] as [$code, $class]) {
            $this->device->gsc = [$code];
            $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
            $this->processAll();

            $this->assertSame($class, $this->outbox($invoice)->last_error_class);
            $this->assertCount(0, $this->device->posts);
        }

        $this->assertNotContains('POST /api/pin', $this->device->paths);
    }

    public function test_unknown_tax_label_and_missing_default_label_are_rejected_without_sending(): void
    {
        $setting = $this->settingModel();
        $setting->forceFill(['default_tax_label' => 'X'])->save();
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertSame(FiscalOutbox::FAILED, $this->outbox($invoice)->status);
        $this->assertSame('unknown_tax_label', $this->outbox($invoice)->last_error_class);
        $this->assertCount(0, $this->device->posts);

        $setting->forceFill(['default_tax_label' => null])->save();
        $second = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertSame('missing_tax_label', $this->outbox($second)->last_error_class);
        $this->assertCount(0, $this->device->posts);
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($second)->status);
    }

    public function test_tax_labels_come_only_from_the_device_status_cyrillic_included(): void
    {
        $this->settingModel()->forceFill(['default_tax_label' => 'Ђ'])->save();
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        /** @var array<string, mixed> $req */
        $req = $this->device->posts[0]['body']['invoiceRequest'];
        $this->assertSame(['Ђ'], $req['items'][0]['labels']);
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertNull(config('fiscalization.jurisdictions.ba-srp.tax_label'), 'poreska oznaka nije u konfiguraciji');
    }

    // --------------------------------------------------------- GTIN i privatnost

    public function test_gtin_is_stable_per_catalog_item_and_name_never_comes_from_the_price_item(): void
    {
        $service = $this->makeService($this->organization, ['name' => 'Pregled']);
        $a = PriceItemFactory::new($this->organization, ['name' => self::CLINICAL_NAME, 'amount_min' => '80.00', 'service_id' => $service->id]);
        $b = PriceItemFactory::new($this->organization, ['name' => 'Druga', 'amount_min' => '20.00']);

        $codes = app(FiscalItemCodes::class);
        $first = $codes->forPriceItem($this->organization->id, $a->id);
        $again = $codes->forPriceItem($this->organization->id, $a->id);
        $other = $codes->forPriceItem($this->organization->id, $b->id);

        $this->assertSame($first->code(), $again->code(), 'deterministicki: isti artikal, isti kod');
        $this->assertNotSame($first->code(), $other->code());
        $this->assertGreaterThanOrEqual(8, strlen($first->code()));
        $this->assertMatchesRegularExpression('/^\d{8,14}$/', $first->code());
        $this->assertSame(1, FiscalItemCode::withoutTenantScope()->where('price_item_id', $a->id)->count());

        $this->assertSame('Pregled', $codes->nameFor($this->organization->id, $a, $first));
        $this->assertSame('Usluga', $codes->nameFor($this->organization->id, $b, $other), 'bez usluge: genericki naziv');

        $invoice = app(InvoiceService::class)->issue($this->organization, PatientIdentity::create([]), null, [$a->id, $b->id]);
        $this->assertCount(2, $invoice->lines()->get());
    }

    public function test_request_carries_only_service_name_and_amount_never_clinical_or_patient_data(): void
    {
        $service = $this->makeService($this->organization, ['name' => 'Endodoncija']);
        $item = PriceItemFactory::new($this->organization, ['name' => self::CLINICAL_NAME, 'amount_min' => '180.00', 'service_id' => $service->id]);
        $patient = PatientIdentity::create([]);
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required, $item, $patient);
        $this->processAll();

        $wire = (string) json_encode($this->device->posts[0]['body']);
        $stored = (string) json_encode(DB::table('fiscal_outbox')->get()).(string) json_encode(DB::table('fiscal_receipts')->get());

        foreach ([self::CLINICAL_NAME, 'dijagnoza', 'apikalni', $item->id, $patient->id, $invoice->id] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $wire);
            $this->assertStringNotContainsStringIgnoringCase($needle, (string) json_encode($this->outbox($invoice)->payload));
        }
        $this->assertStringContainsString('Endodoncija', $wire);
        $this->assertStringNotContainsString($patient->id, $stored);

        /** @var array<string, mixed> $req */
        $req = $this->device->posts[0]['body']['invoiceRequest'];
        $this->assertSame(['name', 'gtin', 'labels', 'totalAmount', 'unitPrice', 'quantity'], array_keys($req['items'][0]));
    }

    public function test_audit_events_have_no_patient_identifier(): void
    {
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();
        app(AuditLogger::class)->flush();

        $row = DB::table('access_audit_logs')->where('action', 'fiscal.receipt_issued')->where('resource_id', $this->outbox($invoice)->id)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->patient_identity_id);
    }

    // ---------------------------------------------------- idempotencija i ishodi

    public function test_repeated_collection_does_not_create_a_second_request_or_second_fiscal_receipt(): void
    {
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        app(InvoiceService::class)->markPaid($invoice->refresh());
        $this->processAll();
        $this->artisanCommand('fiscal:process')->assertSuccessful();

        $this->assertSame(1, FiscalOutbox::withoutTenantScope()->where('invoice_id', $invoice->id)->count());
        $this->assertCount(1, $this->device->posts);
        $this->assertCount(1, $this->receipts($invoice));
    }

    public function test_unknown_outcome_is_reconciled_by_request_id_without_sending_twice(): void
    {
        $this->device->postQueue = ['timeout_after'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $entry = $this->outbox($invoice);
        $this->assertSame(FiscalOutbox::NEEDS_RECONCILE, $entry->status);
        $this->assertSame('transport', $entry->last_error_class);
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status);

        $this->travel(2)->minutes();
        $this->artisanCommand('fiscal:reconcile')->assertSuccessful();

        $this->assertCount(1, $this->device->posts, 'ponovno slanje nije bilo');
        $this->assertContains('GET /api/invoices/request/'.$entry->request_id, $this->device->paths);
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertSame(InvoiceStatus::Paid, $this->fresh($invoice)->status);
        $this->assertCount(1, $this->receipts($invoice));
    }

    public function test_unknown_outcome_with_empty_lookup_resends_with_the_same_request_id(): void
    {
        $this->device->postQueue = ['lost'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();
        $this->assertSame(FiscalOutbox::NEEDS_RECONCILE, $this->outbox($invoice)->status);

        $this->travel(2)->minutes();
        $this->artisanCommand('fiscal:reconcile')->assertSuccessful();

        $this->assertCount(2, $this->device->posts);
        $this->assertSame($this->device->posts[0]['request_id'], $this->device->posts[1]['request_id']);
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertCount(1, $this->receipts($invoice));
    }

    public function test_empty_lookup_after_the_window_needs_a_human_instead_of_resending(): void
    {
        $this->device->postQueue = ['lost'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->travel(45)->minutes();
        $this->artisanCommand('fiscal:reconcile')->expectsOutputToContain('ljudsku provjeru')->assertSuccessful();

        $this->assertCount(1, $this->device->posts);
        $this->assertSame(FiscalOutbox::NEEDS_RECONCILE, $this->outbox($invoice)->status);
        $this->assertSame('reconcile_window_expired', $this->outbox($invoice)->last_error_class);
    }

    public function test_manual_resend_after_human_confirmation_requeues_the_row(): void
    {
        $this->device->postQueue = ['lost'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();
        $this->travel(45)->minutes();
        $this->artisanCommand('fiscal:reconcile')->assertSuccessful();
        $entry = $this->outbox($invoice);
        $this->assertSame('reconcile_window_expired', $entry->last_error_class);

        $this->artisanCommand('fiscal:reconcile', ['--resend' => $entry->id])->assertFailed();
        $this->artisanCommand('fiscal:reconcile', ['--resend' => $entry->id, '--organization' => $this->organization->id])->assertSuccessful();
        $this->assertSame(FiscalOutbox::PENDING, $this->outbox($invoice)->status);

        $this->processAll();
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertCount(2, $this->device->posts);
    }

    public function test_inconclusive_lookup_never_causes_a_resend(): void
    {
        $this->device->postQueue = ['timeout_after'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->device->lookupFails = true;
        $this->travel(2)->minutes();
        $this->artisanCommand('fiscal:reconcile')->assertSuccessful();

        $this->assertCount(1, $this->device->posts);
        $this->assertSame(FiscalOutbox::NEEDS_RECONCILE, $this->outbox($invoice)->status);
    }

    // -------------------------------------------------------- greske prije/poslije

    public function test_error_before_fiscalization_fails_without_receipt_and_without_automatic_resend(): void
    {
        $this->device->postQueue = [['status' => 400]];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();
        $this->travel(1)->hour();
        $this->processAll();

        $this->assertSame(FiscalOutbox::FAILED, $this->outbox($invoice)->status);
        $this->assertSame('http_400', $this->outbox($invoice)->last_error_class);
        $this->assertCount(1, $this->device->posts);
        $this->assertCount(0, $this->receipts($invoice));
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status);
        $this->assertNull($this->fresh($invoice)->fiscal_receipt_number);

        // Rucni "pokusaj ponovo" (akcija u panelu) ponovo stavlja zahtjev u red.
        $this->device->postQueue = [];
        app(InvoiceService::class)->markPaid($invoice->refresh());
        $this->processAll();
        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status, (string) $this->outbox($invoice)->last_error_class);
    }

    public function test_server_error_before_fiscalization_is_retried_with_backoff_then_gives_up(): void
    {
        config(['fiscalization.jurisdictions.ba-srp.outbox.max_post_attempts' => 2]);
        $this->device->postQueue = [['status' => 500], ['status' => 500]];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);

        $this->processAll();
        $entry = $this->outbox($invoice);
        $this->assertSame(FiscalOutbox::PENDING, $entry->status);
        $this->assertNotNull($entry->next_attempt_at);
        $this->assertTrue($entry->next_attempt_at->isFuture());

        $this->processAll();
        $this->assertCount(1, $this->device->posts, 'prije isteka backoff-a nema novog pokusaja');

        $this->travel(2)->minutes();
        $this->processAll();
        $this->assertSame(FiscalOutbox::FAILED, $this->outbox($invoice)->status);
        $this->assertSame('max_attempts', $this->outbox($invoice)->last_error_class);
        $this->assertCount(2, $this->device->posts);
    }

    public function test_printer_failure_after_fiscalization_is_marked_fiscalized_and_never_refiscalized(): void
    {
        $this->device->postQueue = ['print_error'];
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $receipt = $this->receipts($invoice)[0];
        $this->assertTrue($receipt->print_error);
        $this->assertTrue($receipt->hasImage(), 'ponovna stampa iz sacuvanog izgleda iz odgovora');
        $this->assertSame(InvoiceStatus::Paid, $this->fresh($invoice)->status);
        $this->assertSame('TESTDEVI-TESTDEVI-101', $this->fresh($invoice)->fiscal_receipt_number);

        $this->processAll();
        $this->artisanCommand('fiscal:reconcile')->assertSuccessful();
        $this->assertCount(1, $this->device->posts);
    }

    // ---------------------------------------------------- refund / copy / training

    public function test_refund_and_copy_reference_the_fiscal_receipt_number_not_our_invoice_number(): void
    {
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();
        $sale = $this->receipts($invoice)[0];

        $outbox = app(FiscalOutboxService::class);
        $setting = $this->settingModel();
        $refund = $outbox->enqueueRefund($invoice->refresh(), $setting);
        $copy = $outbox->enqueueCopy($invoice, $setting);
        $this->assertSame($refund->id, $outbox->enqueueRefund($invoice, $setting)->id, 'idempotentno');
        $this->processAll();

        $refundBody = $this->bodyFor($refund->request_id);
        $this->assertSame('Normal', $refundBody['invoiceType']);
        $this->assertSame('Refund', $refundBody['transactionType']);
        $this->assertSame($sale->fiscal_number, $refundBody['referentDocumentNumber']);
        $this->assertNotSame($invoice->id, $refundBody['referentDocumentNumber']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}[+-]\d\d:\d\d$/', $refundBody['referentDocumentDT']);
        $this->assertSame($sale->issued_at?->getTimestamp(), (new \DateTimeImmutable($refundBody['referentDocumentDT']))->getTimestamp());

        $copyBody = $this->bodyFor($copy->request_id);
        $this->assertSame('Copy', $copyBody['invoiceType']);
        $this->assertSame($sale->fiscal_number, $copyBody['referentDocumentNumber']);

        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice, 'refund')->status);
        $this->assertSame($sale->fiscal_number, $this->receipts($invoice, 'refund')[0]->referent_number);
        // Refundacija ne mijenja fiskalni trag prodaje na fakturi.
        $this->assertSame($sale->fiscal_number, $this->fresh($invoice)->fiscal_receipt_number);
    }

    public function test_refund_without_a_fiscalized_sale_is_refused(): void
    {
        $invoice = $this->paidInvoice(FiscalOperatingMode::Optional);
        $this->expectException(\RuntimeException::class);
        app(FiscalOutboxService::class)->enqueueRefund($invoice, $this->settingModel());
    }

    public function test_training_receipts_are_sent_as_training_and_never_recorded_as_fiscal_sales(): void
    {
        $this->settingModel()->forceFill(['training_mode' => true])->save();
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);

        $this->assertSame(InvoiceStatus::Paid, $this->fresh($invoice)->status, 'probni rad ne drzi naplatu');
        $this->processAll();

        /** @var array<string, mixed> $req */
        $req = $this->device->posts[0]['body']['invoiceRequest'];
        $this->assertSame('Training', $req['invoiceType']);
        $this->assertSame('Sale', $req['transactionType']);
        $this->assertNull($this->fresh($invoice)->fiscal_receipt_number);
        $this->assertSame('training', $this->receipts($invoice, 'training')[0]->kind->value);
    }

    public function test_training_is_refused_in_production_unless_explicitly_allowed(): void
    {
        $this->settingModel()->forceFill(['training_mode' => true])->save();
        $this->app['env'] = 'production';

        try {
            $this->expectException(FiscalConfigurationException::class);
            $invoice = $this->makeIssuedInvoice(null, null);
            app(FiscalOutboxService::class)->enqueueSale($invoice, $this->settingModel());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    // ------------------------------------------------------- transport i kljuc

    public function test_cloud_transport_sends_the_serial_header_and_has_no_default_url(): void
    {
        $setting = $this->settingModel();
        $setting->forceFill(['transport' => FiscalTransport::Cloud, 'base_url' => null])->save();
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertSame('config_invalid', $this->outbox($invoice)->last_error_class, 'OFS Cloud URL nije u dokumentaciji: nema zadane vrijednosti');
        $this->assertSame([], $this->device->paths);

        $setting->forceFill(['base_url' => 'https://cloud.test'])->save();
        $this->travel(10)->minutes();
        $this->processAll();

        $this->assertSame(FiscalOutbox::SENT, $this->outbox($invoice)->status);
        $this->assertTrue($this->device->requests[0]->hasHeader('X-Teron-SerialNumber', '01-0001-TESTSERIAL'));
    }

    public function test_local_transport_does_not_send_the_cloud_header_and_uses_bearer(): void
    {
        $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        foreach ($this->device->requests as $request) {
            $this->assertFalse($request->hasHeader('X-Teron-SerialNumber'));
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.FakeOfsDevice::KEY));
        }
        $this->assertStringStartsWith('application/json', $this->device->requests[2]->header('Content-Type')[0]);
        $this->assertStringContainsString('charset=UTF-8', $this->device->requests[2]->header('Content-Type')[0]);
    }

    public function test_api_key_is_encrypted_hidden_and_never_in_logs_dumps_or_messages(): void
    {
        $setting = $this->settingModel();

        $raw = (string) DB::table('fiscal_settings')->where('id', $setting->id)->value('api_key_enc');
        $this->assertNotSame('', $raw);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, $raw);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, (string) json_encode($setting));
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, (string) json_encode($setting->toArray()));
        $this->assertTrue($setting->hasApiKey());

        $profile = new FiscalProfile('ba-srp', FiscalTransport::Local, 'http://x.test', FakeOfsDevice::KEY);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, print_r($profile, true));
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, serialize($profile));
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, var_export($profile->__debugInfo(), true));

        // Poslije rada: ni izlaz komande, ni audit, ni outbox, ni device_state ne sadrze kljuc.
        $invoice = $this->paidInvoice(FiscalOperatingMode::Required);
        $this->device->postQueue = [['status' => 400]];
        $this->processAll();
        app(AuditLogger::class)->flush();
        $dump = (string) json_encode([
            DB::table('fiscal_outbox')->get(), DB::table('fiscal_receipts')->get(),
            DB::table('fiscal_settings')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('access_audit_logs')->where('action', 'like', 'fiscal.%')->get(),
        ]);
        $this->assertStringNotContainsString(FakeOfsDevice::KEY, $dump);
        $this->assertStringNotContainsString('ofs.test', (string) json_encode(DB::table('fiscal_outbox')->get()), 'URL nije u outbox-u');
        $this->assertSame(FiscalOutbox::FAILED, $this->outbox($invoice)->status);
    }

    public function test_unsafe_urls_are_rejected(): void
    {
        foreach (['ftp://x', 'http://user:pw@x.test', 'http://169.254.169.254/latest', 'nonsense', 'http://x.test/?k=1'] as $url) {
            try {
                FiscalUrl::normalize($url);
                $this->fail("URL treba odbiti: {$url}");
            } catch (FiscalConfigurationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('http://192.168.1.50:3566', FiscalUrl::normalize('http://192.168.1.50:3566/'));
    }

    // ----------------------------------------------------------- off / ostali

    public function test_mode_off_keeps_the_existing_flow_and_sends_nothing(): void
    {
        $this->settingModel()->forceFill(['mode' => FiscalOperatingMode::Off])->save();
        $invoice = app(InvoiceService::class)->issue($this->organization, PatientIdentity::create([]), null, []);

        try {
            app(InvoiceService::class)->markPaid($invoice);
        } catch (\Throwable) {
            // Stari sinkroni put je za RS fail-closed (postojece ponasanje).
        }

        $this->assertSame(0, FiscalOutbox::withoutTenantScope()->count());
        $this->assertSame([], $this->device->paths);
        $this->assertSame(InvoiceStatus::Issued, $this->fresh($invoice)->status);
    }

    public function test_status_is_cached_briefly_between_preflight_and_send(): void
    {
        $this->paidInvoice(FiscalOperatingMode::Required);
        $this->processAll();

        $this->assertCount(1, array_filter($this->device->paths, fn (string $p): bool => $p === 'GET /api/status'));
    }

    // ------------------------------------------------------------------ helpers

    private function settingModel(): FiscalSetting
    {
        $setting = FiscalSetting::withoutTenantScope()->where('organization_id', $this->organization->id)->first();

        if ($setting instanceof FiscalSetting) {
            return $setting;
        }

        return FiscalSetting::create([
            'organization_id' => $this->organization->id,
            'jurisdiction' => 'ba-srp',
            'mode' => FiscalOperatingMode::Required,
            'transport' => FiscalTransport::Local,
            'base_url' => 'http://ofs.test:3566',
            'api_key_enc' => FakeOfsDevice::KEY,
            'device_serial' => '01-0001-TESTSERIAL',
            'default_tax_label' => 'F',
        ]);
    }

    // ------------------------------------------------------------ termini: avansi

    public function test_invoice_with_deposit_or_voucher_payment_is_not_routed_through_the_outbox(): void
    {
        $this->settingModel()->forceFill(['mode' => FiscalOperatingMode::Required])->save();
        $plain = $this->makeIssuedInvoice(null, null);
        $this->assertNotNull(app(FiscalOutboxService::class)->settingFor($plain), 'Obican racun ide kroz outbox.');
        $this->assertFalse(FiscalAdvanceGuard::carriesAdvance($plain));

        // Racun na koji je primijenjen depozit je avans: ne ide kroz outbox [PROVJERA].
        $withDeposit = $this->makeIssuedInvoice(null, null);
        $location = Location::query()->where('organization_id', $this->organization->id)->first() ?? Location::create(['organization_id' => $this->organization->id, 'name' => 'L', 'address_line' => 'x', 'city' => 'Banja Luka', 'country_code' => 'BA', 'timezone' => 'UTC']);
        $appointment = Appointment::create([
            'organization_id' => $this->organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => PatientIdentity::create([])->id,
            'slot' => new TimeRange(CarbonImmutable::now()->addDay(), CarbonImmutable::now()->addDay()->addMinutes(30)),
            'status' => AppointmentStatus::Confirmed,
        ]);
        AppointmentDeposit::create([
            'organization_id' => $this->organization->id,
            'appointment_id' => $appointment->id,
            'invoice_id' => $plain->id,
            'applied_invoice_id' => $withDeposit->id,
            'amount' => '10.00',
            'expires_at' => CarbonImmutable::now()->addDay(),
        ]);
        $this->assertTrue(FiscalAdvanceGuard::carriesAdvance($withDeposit));
        $this->assertNull(app(FiscalOutboxService::class)->settingFor($withDeposit));

        // Placanje bonom/paketom: nema novca u kasi, prihod je ranije prijavljen kao avans.
        $voucher = $this->makeIssuedInvoice(null, null);
        $payments = app(PaymentService::class);
        $payments->markCompleted($payments->record($voucher, 'voucher', 180.0));
        $this->assertNull(app(FiscalOutboxService::class)->settingFor($voucher));
    }

    private function makeIssuedInvoice(?PriceItem $item, ?PatientIdentity $patient): Invoice
    {
        $item ??= PriceItemFactory::new($this->organization, ['name' => self::CLINICAL_NAME, 'amount_min' => '180.00']);

        return app(InvoiceService::class)->issue($this->organization, $patient ?? PatientIdentity::create([]), null, [$item->id]);
    }

    private function paidInvoice(FiscalOperatingMode $mode, ?PriceItem $item = null, ?PatientIdentity $patient = null): Invoice
    {
        $this->settingModel()->forceFill(['mode' => $mode])->save();
        $invoice = $this->makeIssuedInvoice($item, $patient);
        app(CollectPaymentService::class)->collect($invoice, 'cash', (string) $invoice->total_amount);

        return $invoice;
    }

    private function processAll(): void
    {
        app(FiscalOutboxProcessor::class)->processDue($this->organization->id);
    }

    private function fresh(Invoice $invoice): Invoice
    {
        return Invoice::query()->where('organization_id', $invoice->organization_id)->whereKey($invoice->id)->firstOrFail();
    }

    private function outbox(Invoice $invoice, string $kind = 'sale'): FiscalOutbox
    {
        if ($kind === 'sale' && $this->settingModel()->training_mode) {
            $kind = 'training';
        }

        return FiscalOutbox::withoutTenantScope()->where('invoice_id', $invoice->id)->where('kind', $kind)->orderBy('created_at')->firstOrFail();
    }

    /** @return list<FiscalReceipt> */
    private function receipts(Invoice $invoice, ?string $kind = null): array
    {
        $query = FiscalReceipt::withoutTenantScope()->where('invoice_id', $invoice->id);

        if ($kind !== null) {
            $query->where('kind', $kind);
        }

        return $query->orderBy('created_at')->get()->all();
    }

    /** @return array<string, mixed> */
    private function bodyFor(string $requestId): array
    {
        foreach ($this->device->posts as $post) {
            if ($post['request_id'] === $requestId) {
                /** @var array<string, mixed> $body */
                $body = $post['body']['invoiceRequest'];

                return $body;
            }
        }

        $this->fail('Nema POST-a za RequestId '.$requestId);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\FiscalReceiptReference;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Models\Invoice;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T1206 FR-007: dokazuje (a) da NullFiscalizationAdapter vraca sintetsku referencu bez ikakvog
 * mreznog poziva, i (b) da InvoiceService::markPaid() STVARNO poziva bilo koji adapter koji je
 * ubrizgan preko FiscalizationAdapter interfejsa — dokazano preko spy implementacije, ne preko
 * stvarnog NullFiscalizationAdapter-a, tako da test doista provjerava poziv (call), ne samo
 * krajnji rezultat koji bi mogao "slucajno" proci i bez poziva.
 */
final class FiscalizationAdapterTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_null_adapter_returns_a_synthetic_local_reference(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);

        $reference = (new NullFiscalizationAdapter)->issueFiscalReceipt($invoice);

        $this->assertStringStartsWith('local-', $reference->reference);
        // issuedAt je vec tipizovan kao CarbonImmutable (assertInstanceOf bi ovdje uvijek bio
        // trivijalno tacan) — smislena provjera je da je vrijeme STVARNO postavljeno na "sada",
        // ne na neku default/nultu vrijednost.
        $this->assertGreaterThan(CarbonImmutable::now()->subMinute(), $reference->issuedAt);
    }

    public function test_null_adapter_returns_a_different_reference_on_each_call(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);
        $invoice = (new InvoiceService(new NullFiscalizationAdapter))->issue($organization, $patient, null, []);

        $adapter = new NullFiscalizationAdapter;

        $this->assertNotSame(
            $adapter->issueFiscalReceipt($invoice)->reference,
            $adapter->issueFiscalReceipt($invoice)->reference,
        );
    }

    public function test_mark_paid_invokes_the_bound_fiscalization_adapter_exactly_once(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        $spy = new SpyFiscalizationAdapter;
        $service = new InvoiceService($spy);

        $invoice = $service->issue($organization, $patient, null, []);
        $this->assertSame(0, $spy->callCount, 'Adapter se ne smije pozvati pri izdavanju, samo pri naplati.');

        $service->markPaid($invoice);

        $this->assertSame(1, $spy->callCount);
        $this->assertSame($invoice->id, $spy->lastInvoice?->id);
    }
}

/**
 * Spy implementacija FiscalizationAdapter-a — namjerno NIJE NullFiscalizationAdapter, da test
 * dokaze da se poziva GENERICKI bind-ovani adapter (kakav bi bio stvaran provajder u produkciji),
 * ne da je ponasanje slucajno vezano za konkretnu Null implementaciju.
 */
final class SpyFiscalizationAdapter implements FiscalizationAdapter
{
    public int $callCount = 0;

    public ?Invoice $lastInvoice = null;

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        $this->callCount++;
        $this->lastInvoice = $invoice;

        return new FiscalReceiptReference('spy-reference', CarbonImmutable::now());
    }
}

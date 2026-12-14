<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxProcessor;
use App\Domain\Billing\InvoiceService;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Models\FiscalSetting;
use App\Models\PatientIdentity;
use App\Support\Fiscal\FiscalOperatingMode;
use Database\Factories\PriceItemFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Billing\Support\FakeOfsDevice;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Faktura u OFS toku u panelu: stanje "ceka fiskalizaciju", razlog, prikaz racuna (samo slika iz
 * odgovora), refundacija/kopija pozivaju se na fiskalni broj.
 */
final class PracticeFiscalInvoiceViewTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_waiting_then_fiscalized_invoice_shows_state_receipt_and_follow_up_actions(): void
    {
        Queue::fake();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $practice['organization']->update(['subdivision_code' => 'BA-SRP']);
        $this->actAs($practice);
        config(['fiscalization.jurisdictions.ba-srp.enabled' => true]);
        $device = new FakeOfsDevice;
        $device->install();
        $device->reachable = false;

        FiscalSetting::create([
            'organization_id' => $practice['organization']->id, 'mode' => FiscalOperatingMode::Required, 'base_url' => 'http://ofs.test',
            'api_key_enc' => FakeOfsDevice::KEY, 'default_tax_label' => 'F',
        ]);
        $item = PriceItemFactory::new($practice['organization'], ['amount_min' => '70.00']);
        $invoice = app(InvoiceService::class)->issue($practice['organization'], PatientIdentity::create([]), null, [$item->id]);
        app(CollectPaymentService::class)->collect($invoice, 'cash', '70.00');
        app(FiscalOutboxProcessor::class)->processDue($practice['organization']->id);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getKey()])
            ->assertSee(__('practice.fiscal.state.waiting'))
            ->assertSee(__('practice.fiscal.reason.unreachable'))
            ->assertActionVisible('retryFiscalization')
            ->assertActionHidden('fiscalReceipt')
            ->assertActionHidden('fiscalRefund');

        $device->reachable = true;
        $this->travel(10)->minutes();
        app(FiscalOutboxProcessor::class)->processDue($practice['organization']->id);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getKey()])
            ->assertSee(__('practice.fiscal.state.fiscalized'))
            ->assertSee('TESTDEVI-TESTDEVI-101')
            ->assertActionHidden('retryFiscalization')
            ->assertActionVisible('fiscalReceipt')
            ->assertActionVisible('fiscalRefund')
            ->assertActionVisible('fiscalCopy')
            ->assertDontSee('JOURNAL-MUST-NEVER-BE-STORED');

        // Sadrzaj modala: jedini izgled racuna je slika iz odgovora uredjaja; journal se ne prikazuje.
        $html = view('filament.practice.invoices.fiscal-receipt', ['receipts' => $invoice->fiscalReceipts()->get()])->render();
        $this->assertStringContainsString('data:image/png;base64,UE5HLUlNQUdF', $html);
        $this->assertStringContainsString('TESTDEVI-TESTDEVI-101', $html);
        $this->assertStringNotContainsString('JOURNAL-MUST-NEVER-BE-STORED', $html);
    }
}

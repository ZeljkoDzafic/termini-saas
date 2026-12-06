<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Installments\InstallmentPlanService;
use App\Domain\Billing\PriceItemService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Invoice;
use App\Models\InvoiceInstallment;
use App\Models\PatientIdentity;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Plan otplate na rate (spec 002 UX-04a): zbir rata = iznos fakture, status rate iz zavrsenih uplata.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PracticeInstallmentsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /** @var Practice */
    private array $lastPractice;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_plan_splits_total_exactly_and_payments_cover_installments_in_order(): void
    {
        $invoice = $this->issuedInvoice('100');
        $service = app(InstallmentPlanService::class);

        $rows = $service->plan($invoice, 3, CarbonImmutable::parse('2027-01-31'));

        $this->assertSame(['33.33', '33.33', '33.34'], array_map(fn (InvoiceInstallment $r): string => (string) $r->amount, $rows));
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], array_map(fn (InvoiceInstallment $r): string => $r->due_on->toDateString(), $rows));

        app(CollectPaymentService::class)->collect($invoice, 'cash', '40.00');

        $schedule = $service->schedule($invoice, CarbonImmutable::parse('2027-03-01'));
        $this->assertSame(['paid', 'overdue', 'due'], array_column($schedule, 'status'));
        $this->assertSame('6.67', $schedule[1]['paid']);

        $schedule = $service->schedule($invoice, CarbonImmutable::parse('2027-02-01'));
        $this->assertSame(['paid', 'partial', 'due'], array_column($schedule, 'status'));
    }

    public function test_replanning_replaces_and_invalid_input_is_rejected(): void
    {
        $invoice = $this->issuedInvoice('60');
        $service = app(InstallmentPlanService::class);

        $service->plan($invoice, 3, CarbonImmutable::parse('2027-01-10'));
        $service->plan($invoice, 2, CarbonImmutable::parse('2027-01-10'), 2);
        $this->assertSame(2, InvoiceInstallment::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame('2027-03-10', InvoiceInstallment::query()->where('invoice_id', $invoice->id)->where('sequence', 2)->sole()->due_on->toDateString());

        $this->expectException(InvalidArgumentException::class);
        $service->plan($invoice, 1, CarbonImmutable::parse('2027-01-10'));
    }

    public function test_paid_invoice_cannot_get_a_plan(): void
    {
        $invoice = $this->issuedInvoice('30');
        $invoice->forceFill(['status' => 'paid'])->save();

        $this->expectException(InvalidArgumentException::class);
        app(InstallmentPlanService::class)->plan($invoice, 2, CarbonImmutable::parse('2027-01-10'));
    }

    public function test_other_practice_cannot_replace_or_clear_a_foreign_plan(): void
    {
        $foreign = $this->issuedInvoice('120');
        $owner = $this->lastPractice;
        app(InstallmentPlanService::class)->plan($foreign, 4, CarbonImmutable::parse('2027-01-05'));
        $before = $this->planOf($foreign);
        $this->assertCount(4, $before);

        // Druga ordinacija postaje aktivna; faktura prve joj je dostupna samo kao objekat u memoriji.
        $this->issuedInvoice('10');
        $service = app(InstallmentPlanService::class);

        foreach ([fn () => $service->plan($foreign, 2, CarbonImmutable::parse('2027-02-01')), fn () => $service->clear($foreign)] as $attempt) {
            try {
                $attempt();
                $this->fail('Strana faktura je prihvacena.');
            } catch (InvalidArgumentException) {
            }
        }

        $this->assertSame([], $this->planOf($foreign), 'strane rate nisu vidljive');
        $this->assertSame([], $service->schedule($foreign));

        $this->actAs($owner);
        $this->assertSame($before, $this->planOf($foreign), 'plan ordinacije A je netaknut');
    }

    public function test_plan_is_created_and_shown_on_invoice_page(): void
    {
        $invoice = $this->issuedInvoice('90');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('installmentPlan', ['count' => 3, 'first_due' => '2027-02-01', 'interval' => 1])
            ->assertNotified(PracticeLang::t('practice.billing.installments.saved'));

        $this->assertSame(3, $invoice->installments()->count());

        $view = Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()]);
        $view->assertSee(PracticeLang::t('practice.billing.installments.title'));
        $view->assertSee('01.03.2027');
        $view->callAction('clearInstallmentPlan');
        $view->assertNotified(PracticeLang::t('practice.billing.installments.cleared'));

        $this->assertSame(0, $invoice->installments()->count());

        app(AuditLogger::class)->flush();
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'invoice.installments_planned', 'resource_id' => $invoice->id]);
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'invoice.installments_cleared', 'resource_id' => $invoice->id]);
    }

    /**
     * @return array<string, string>
     */
    private function planOf(Invoice $invoice): array
    {
        return InvoiceInstallment::query()->where('invoice_id', $invoice->id)->orderBy('sequence')->get()
            ->mapWithKeys(fn (InvoiceInstallment $r): array => [$r->due_on->toDateString() => (string) $r->amount])->all();
    }

    private function issuedInvoice(string $amount): Invoice
    {
        $practice = $this->makeBookablePractice();
        $this->lastPractice = $practice;
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Rate Pacijent'), $this->tomorrowAt());
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment);
        $lifecycle->complete($appointment);

        $item = app(PriceItemService::class)->create($practice['organization'], [
            'name' => 'Proteza', 'price_type' => 'fixed', 'amount_min' => $amount, 'currency' => 'BAM',
        ]);

        return InvoiceActions::issue(PatientIdentity::query()->findOrFail($appointment->patient_identity_id), $appointment, [(string) $item->id]);
    }
}

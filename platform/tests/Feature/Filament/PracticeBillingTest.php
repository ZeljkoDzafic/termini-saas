<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\PaymentExceedsBalanceException;
use App\Domain\Billing\PriceItemService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Enums\InvoiceStatus;
use App\Filament\Practice\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Resources\PriceItems\Pages\CreatePriceItem;
use App\Filament\Practice\Resources\PriceItems\PriceItemResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\PatientIdentity;
use App\Models\PriceItem;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-04/PX-05 — naplata u Practice panelu.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PracticeBillingTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        Model::shouldBeStrict();
    }

    protected function tearDown(): void
    {
        Model::shouldBeStrict(false);

        parent::tearDown();
    }

    public function test_finance_and_owner_manage_billing_but_reception_and_dentist_do_not(): void
    {
        foreach ([[Role::OwnerAdmin, true], [Role::Finance, true], [Role::Reception, false], [Role::Dentist, false]] as [$role, $allowed]) {
            $practice = $this->makeBookablePractice($role);
            $this->actAs($practice);

            $this->assertSame($allowed, InvoiceResource::canViewAny(), $role->value.' viewAny');
            $this->assertSame($allowed, PriceItemResource::canCreate(), $role->value.' create price item');
        }
    }

    public function test_price_item_is_created_through_service_and_audited(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        Livewire::test(CreatePriceItem::class)
            ->fillForm(['name' => 'Kompozitna plomba', 'price_type' => 'fixed', 'amount_min' => '80', 'currency' => 'BAM', 'active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = PriceItem::query()->where('name', 'Kompozitna plomba')->sole();
        $this->assertSame('80.00', (string) $item->amount_min);
        $this->assertNull($item->amount_max);

        app(AuditLogger::class)->flush();
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'priceitem.created', 'resource_id' => $item->id]);
    }

    public function test_invoice_from_completed_appointment_with_partial_then_full_payment(): void
    {
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
        [$practice, $appointment] = $this->completedAppointment();
        $this->priceItem($practice, 'Kontrolni pregled', '50', $practice['service']->id);

        Livewire::test(ListAppointments::class, ['activeTab' => 'all'])
            ->assertTableActionVisible('createInvoice', $appointment)
            ->callTableAction('createInvoice', $appointment);

        $invoice = Invoice::query()->where('appointment_id', $appointment->id)->sole();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame('50.00', (string) $invoice->total_amount);

        $view = Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()]);
        $view->callAction('recordPayment', ['amount' => '20', 'method' => 'cash']);
        $view->assertNotified(PracticeLang::t('practice.billing.notifications.payment_recorded'));

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame('30.00', CollectPaymentService::balance($invoice));

        $view->callAction('recordPayment', ['amount' => '30', 'method' => 'card']);
        $view->assertNotified(PracticeLang::t('practice.billing.notifications.invoice_paid'));

        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        // Termin sa racunom vise ne nudi "Napravi racun".
        Livewire::test(ListAppointments::class, ['activeTab' => 'all'])
            ->assertTableActionHidden('createInvoice', $appointment);
    }

    public function test_overpayment_is_rejected_and_nothing_is_recorded(): void
    {
        [$practice, $appointment] = $this->completedAppointment();
        $invoice = $this->invoiceFor($practice, $appointment, '40');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('recordPayment', ['amount' => '100', 'method' => 'cash'])
            ->assertNotified(PracticeLang::t('practice.billing.notifications.failed'));

        $this->assertSame('0.00', CollectPaymentService::paidAmount($invoice));
    }

    public function test_full_payment_without_configured_fiscalization_keeps_invoice_issued_and_warns(): void
    {
        [$practice, $appointment] = $this->completedAppointment();
        $invoice = $this->invoiceFor($practice, $appointment, '40');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('recordPayment', ['amount' => '40', 'method' => 'cash'])
            ->assertNotified(PracticeLang::t('practice.billing.notifications.payment_recorded'));

        // Fail-closed: bez podesene jurisdikcije racun NE postaje placen bez fiskalnog racuna.
        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status);
        $this->assertSame('40.00', CollectPaymentService::paidAmount($invoice));
    }

    public function test_fiscalization_can_be_retried_without_collecting_more_money(): void
    {
        [$practice, $appointment] = $this->completedAppointment();
        $invoice = $this->invoiceFor($practice, $appointment, '40');

        // Bez jurisdikcije: placeno u cijelosti, ali racun ostaje izdat.
        $result = app(CollectPaymentService::class)->collect($invoice, 'cash', '40');
        $this->assertFalse($result['fiscalized']);
        $this->assertTrue(CollectPaymentService::awaitsFiscalization($invoice->refresh()));

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionHidden('recordPayment')
            ->assertActionVisible('retryFiscalization');

        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('retryFiscalization')
            ->assertNotified(PracticeLang::t('practice.billing.notifications.invoice_paid'));

        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame('40.00', CollectPaymentService::paidAmount($invoice));
    }

    public function test_payment_checks_balance_against_current_database_state(): void
    {
        [$practice, $appointment] = $this->completedAppointment();
        $invoice = $this->invoiceFor($practice, $appointment, '40');
        $stale = Invoice::query()->findOrFail($invoice->id);

        app(CollectPaymentService::class)->collect($invoice, 'cash', '30');

        $this->expectException(PaymentExceedsBalanceException::class);
        app(CollectPaymentService::class)->collect($stale, 'cash', '30');
    }

    public function test_invoice_with_payment_cannot_be_voided(): void
    {
        [$practice, $appointment] = $this->completedAppointment();
        $invoice = $this->invoiceFor($practice, $appointment, '40');
        app(CollectPaymentService::class)->collect($invoice, 'cash', '10');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionHidden('void');

        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status);
    }

    public function test_invoice_list_shows_only_own_organization(): void
    {
        [$practiceA, $appointmentA] = $this->completedAppointment();
        $mine = $this->invoiceFor($practiceA, $appointmentA, '40');

        [$practiceB, $appointmentB] = $this->completedAppointment();
        $theirs = $this->invoiceFor($practiceB, $appointmentB, '40');

        $this->actAs($practiceA);

        Livewire::test(ListInvoices::class, ['activeTab' => 'all'])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    }

    /**
     * @return array{0: Practice, 1: Appointment}
     */
    private function completedAppointment(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Racun Pacijent'), $this->tomorrowAt());

        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($appointment);
        $lifecycle->complete($appointment);

        return [$practice, $appointment];
    }

    /**
     * @param  Practice  $practice
     */
    private function priceItem(array $practice, string $name, string $amount, ?string $serviceId = null): PriceItem
    {
        return app(PriceItemService::class)->create($practice['organization'], [
            'name' => $name,
            'price_type' => 'fixed',
            'amount_min' => $amount,
            'service_id' => $serviceId,
            'currency' => 'BAM',
        ]);
    }

    /**
     * @param  Practice  $practice
     */
    private function invoiceFor(array $practice, Appointment $appointment, string $amount): Invoice
    {
        $this->actAs($practice);
        $item = $this->priceItem($practice, 'Usluga '.$amount, $amount);

        return InvoiceActions::issue(
            PatientIdentity::query()->findOrFail($appointment->patient_identity_id),
            $appointment,
            [(string) $item->id],
        );
    }
}

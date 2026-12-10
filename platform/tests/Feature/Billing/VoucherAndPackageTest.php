<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\Packages\PackageException;
use App\Domain\Billing\Packages\PackageService;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Billing\Vouchers\VoucherException;
use App\Domain\Billing\Vouchers\VoucherService;
use App\Enums\ClientPackageStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\VoucherStatus;
use App\Filament\Practice\Resources\ClientPackages\ClientPackageResource;
use App\Filament\Practice\Resources\ClientPackages\Pages\ListClientPackages;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Practice\Resources\ServicePackages\Pages\CreateServicePackage;
use App\Filament\Practice\Resources\ServicePackages\Pages\ListServicePackages;
use App\Filament\Practice\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Practice\Resources\Vouchers\VoucherResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientPackage;
use App\Models\Invoice;
use App\Models\PackageRedemption;
use App\Models\PatientIdentity;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * T-09 / P4-03: poklon bonovi (kod, saldo, istek, iskoristenje pri placanju racuna) i paketi
 * termina (prodaja, iskoristenje, istek, korekcija) — sa dnevnikom samo za dopisivanje i auditom.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class VoucherAndPackageTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
    }

    public function test_features_are_gated_by_plan_with_a_clear_error(): void
    {
        $practice = $this->practice(plan: 'start');

        try {
            app(VoucherService::class)->issue($practice['organization']->id, '50.00');
            $this->fail('Start plan ne otkljucava bonove.');
        } catch (FeatureNotInPlanException $e) {
            $this->assertStringContainsString('Start', $e->getMessage());
        }

        $offer = $this->offer($practice, 5, '200');
        $this->expectException(FeatureNotInPlanException::class);
        app(PackageService::class)->sell($offer, $this->patient($practice)->id);
    }

    public function test_voucher_is_issued_with_unique_code_balance_and_ledger(): void
    {
        $practice = $this->practice();
        $service = app(VoucherService::class);

        $a = $service->issue($practice['organization']->id, '50.00', 'BAM', now()->addYear()->toImmutable(), 'Mama', null, 'Rodjendan');
        $b = $service->issue($practice['organization']->id, '30.00');

        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{12}$/', $a->code);
        $this->assertNotSame($a->code, $b->code);
        $this->assertSame('50.00', (string) $a->balance);
        $this->assertSame(VoucherStatus::Active, $a->status);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', VoucherService::format($a->code));

        $ledger = VoucherTransaction::query()->where('voucher_id', $a->id)->sole();
        $this->assertSame('issue', $ledger->type);
        $this->assertSame('50.00', (string) $ledger->amount);

        // Trazenje po kodu ignorise razmake, crtice i velika/mala slova.
        $this->assertSame($a->id, $service->findByCode(strtolower(VoucherService::format($a->code)))?->id);
        $this->assertNull($service->findByCode('NEPOSTOJI'));

        $this->expectException(VoucherException::class);
        $service->issue($practice['organization']->id, '0.00');
    }

    public function test_voucher_redemption_pays_the_invoice_partially_then_fully_and_keeps_an_audit_trail(): void
    {
        $practice = $this->practice();
        $invoice = $this->invoice($practice, '100');
        $voucher = app(VoucherService::class)->issue($practice['organization']->id, '60.00');

        $first = app(VoucherService::class)->redeem($voucher, $invoice, '40.00');
        $this->assertFalse($first['paid_in_full']);
        $this->assertSame('20.00', (string) $voucher->refresh()->balance);
        $this->assertSame('60.00', CollectPaymentService::balance($invoice->refresh()));
        $this->assertSame(PaymentMethod::Voucher, Payment::query()->where('invoice_id', $invoice->id)->sole()->method);

        // Bez iznosa: koliko stane (saldo bona 20 < dug 60).
        $second = app(VoucherService::class)->redeem($voucher, $invoice);
        $this->assertSame('20.00', $second['amount']);
        $this->assertSame(VoucherStatus::Redeemed, $voucher->refresh()->status);
        $this->assertSame('0.00', (string) $voucher->balance);

        $rest = app(CollectPaymentService::class)->collect($invoice->refresh(), 'cash', '40.00');
        $this->assertTrue($rest['paid_in_full']);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $ledger = VoucherTransaction::query()->where('voucher_id', $voucher->id)->orderBy('created_at')->orderBy('balance_after', 'desc')->get();
        $this->assertSame(['issue', 'redeem', 'redeem'], $ledger->pluck('type')->all());
        $this->assertSame(['60.00', '-40.00', '-20.00'], $ledger->map(fn (VoucherTransaction $t): string => (string) $t->amount)->all());
        $last = $ledger->last();
        $this->assertNotNull($last);
        $this->assertNotNull($last->payment_id);
        $this->assertSame($invoice->id, $last->invoice_id);

        $this->expectException(VoucherException::class);
        app(VoucherService::class)->redeem($voucher, $this->invoice($practice, '10'));
    }

    public function test_voucher_rejects_overspend_currency_mismatch_expiry_and_cancelled(): void
    {
        $practice = $this->practice();
        $service = app(VoucherService::class);
        $voucher = $service->issue($practice['organization']->id, '30.00');

        $this->assertReason(VoucherException::AMOUNT_TOO_HIGH, fn () => $service->redeem($voucher, $this->invoice($practice, '100'), '31.00'));
        $this->assertReason(VoucherException::AMOUNT_TOO_HIGH, fn () => $service->redeem($voucher, $this->invoice($practice, '10'), '20.00'), 'vise od duga racuna');
        $this->assertReason(VoucherException::INVALID_AMOUNT, fn () => $service->redeem($voucher, $this->invoice($practice, '10'), '0'));
        $this->assertReason(VoucherException::CURRENCY_MISMATCH, fn () => $service->redeem($voucher, $this->invoice($practice, '10', 'EUR')));
        $this->assertSame('30.00', (string) $voucher->refresh()->balance, 'neuspjeli pokusaji ne diraju saldo');

        $draft = Invoice::create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $this->patient($practice)->id, 'total_amount' => '10', 'currency' => 'BAM']);
        $this->assertReason(VoucherException::INVOICE_NOT_PAYABLE, fn () => $service->redeem($voucher, $draft));

        $cancelled = $service->cancel($voucher, 'Greska pri unosu');
        $this->assertSame(VoucherStatus::Cancelled, $cancelled->status);
        $this->assertSame('0.00', (string) $cancelled->balance);
        $this->assertReason(VoucherException::NOT_ACTIVE, fn () => $service->redeem($voucher, $this->invoice($practice, '10')));
        $this->assertSame(['issue', 'cancel'], VoucherTransaction::query()->where('voucher_id', $voucher->id)->orderBy('created_at')->pluck('type')->all());
    }

    public function test_expired_voucher_cannot_be_used_and_scheduler_command_expires_due_vouchers(): void
    {
        $practice = $this->practice();
        $service = app(VoucherService::class);
        $stale = $service->issue($practice['organization']->id, '25.00', 'BAM', CarbonImmutable::now()->addDay());
        $stale->forceFill(['expires_at' => now()->subHour()->utc()])->save();

        $this->assertReason(VoucherException::EXPIRED, fn () => $service->redeem($stale, $this->invoice($practice, '10')));
        $this->assertSame(VoucherStatus::Expired, $stale->refresh()->status, 'istek se trajno upisuje');
        $this->assertSame(['issue', 'expire'], VoucherTransaction::query()->where('voucher_id', $stale->id)->orderBy('created_at')->pluck('type')->all());

        $due = $service->issue($practice['organization']->id, '15.00', 'BAM', CarbonImmutable::now()->addDay());
        $due->forceFill(['expires_at' => now()->subMinute()->utc()])->save();
        app(TenantContext::class)->forget();

        $this->artisanCommand('billing:expire-vouchers-and-packages')->assertExitCode(0);

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(VoucherStatus::Expired, $due->refresh()->status);
    }

    public function test_ledgers_are_append_only(): void
    {
        $practice = $this->practice();
        $voucher = app(VoucherService::class)->issue($practice['organization']->id, '10.00');
        $transaction = VoucherTransaction::query()->where('voucher_id', $voucher->id)->sole();

        $this->expectException(QueryException::class);
        VoucherTransaction::query()->whereKey($transaction->id)->update(['note' => 'izmjena']);
    }

    public function test_package_is_sold_with_snapshot_value_expiry_and_ledger(): void
    {
        $practice = $this->practice();
        $offer = $this->offer($practice, 5, '200');
        $patient = $this->patient($practice);

        $package = app(PackageService::class)->sell($offer, $patient->id);

        $this->assertSame(5, $package->sessions_remaining);
        $this->assertSame('40.00', (string) $package->session_value);
        $this->assertSame(ClientPackageStatus::Active, $package->status);
        $this->assertNotNull($package->expires_at);
        $this->assertSame(['sale'], PackageRedemption::query()->where('client_package_id', $package->id)->pluck('type')->all());

        // Kasnija promjena cijene ponude ne mijenja vec prodani paket.
        $offer->forceFill(['price' => '500'])->save();
        $this->assertSame('40.00', (string) $package->refresh()->session_value);

        $offer->forceFill(['active' => false])->save();
        $this->assertReason(PackageException::OFFER_INACTIVE, fn () => app(PackageService::class)->sell($offer, $patient->id));
    }

    public function test_package_session_pays_the_invoice_until_exhausted(): void
    {
        $practice = $this->practice();
        $patient = $this->patient($practice);
        $package = app(PackageService::class)->sell($this->offer($practice, 2, '100'), $patient->id);

        $first = $this->invoice($practice, '50', patient: $patient);
        $result = app(PackageService::class)->redeem($package, $first);
        $this->assertSame('50.00', $result['amount']);
        $this->assertTrue($result['paid_in_full']);
        $this->assertSame(InvoiceStatus::Paid, $first->refresh()->status);
        $this->assertSame(1, $package->refresh()->sessions_remaining);
        $this->assertSame(PaymentMethod::Package, Payment::query()->where('invoice_id', $first->id)->sole()->method);

        // Termin skuplji od vrijednosti paketa: paket pokriva svoj dio, ostatak se naplacuje.
        $second = $this->invoice($practice, '80', patient: $patient);
        $partial = app(PackageService::class)->redeem($package, $second);
        $this->assertSame('50.00', $partial['amount']);
        $this->assertFalse($partial['paid_in_full']);
        $this->assertSame(ClientPackageStatus::Exhausted, $package->refresh()->status);
        $this->assertSame(0, $package->sessions_remaining);

        $this->assertReason(PackageException::EXHAUSTED, fn () => app(PackageService::class)->redeem($package, $this->invoice($practice, '10', patient: $patient)));
        $this->assertSame(['sale', 'redeem', 'redeem'], PackageRedemption::query()->where('client_package_id', $package->id)->orderBy('created_at')->orderBy('balance_after', 'desc')->pluck('type')->all());
    }

    public function test_package_only_works_for_its_client_and_service(): void
    {
        $practice = $this->practice();
        $owner = $this->patient($practice);
        $package = app(PackageService::class)->sell($this->offer($practice, 3, '90', service: $practice['service']), $owner->id);

        $this->assertReason(PackageException::WRONG_CLIENT, fn () => app(PackageService::class)->redeem($package, $this->invoice($practice, '30')));

        $otherService = $this->makeService($practice['organization'], ['name' => 'Druga usluga']);
        $appointment = $this->bookFor($practice, $owner, $this->tomorrowAt('13:00'));
        $appointment->forceFill(['service_id' => $otherService->id])->save();
        $invoice = $this->invoice($practice, '30', patient: $owner);
        $invoice->forceFill(['appointment_id' => $appointment->id])->save();

        $this->assertReason(PackageException::WRONG_SERVICE, fn () => app(PackageService::class)->redeem($package, $invoice));
        // Jedan termin je rezervisan pri zakazivanju (spec 004 X19); naplata ga ne umanjuje ponovo.
        $this->assertSame(2, $package->refresh()->sessions_remaining);
    }

    public function test_package_expiry_restore_and_cancel(): void
    {
        $practice = $this->practice();
        $patient = $this->patient($practice);
        $packages = app(PackageService::class);

        $stale = $packages->sell($this->offer($practice, 4, '80'), $patient->id);
        $stale->forceFill(['expires_at' => now()->subDay()->utc()])->save();
        $this->assertReason(PackageException::EXPIRED, fn () => $packages->redeem($stale, $this->invoice($practice, '20', patient: $patient)));
        $this->assertSame(ClientPackageStatus::Expired, $stale->refresh()->status);
        $this->assertSame(['sale', 'expire'], PackageRedemption::query()->where('client_package_id', $stale->id)->orderBy('created_at')->pluck('type')->all());

        $package = $packages->sell($this->offer($practice, 3, '90'), $patient->id);
        $this->assertReason(PackageException::NOTHING_TO_RESTORE, fn () => $packages->restore($package));
        $packages->redeem($package, $this->invoice($practice, '30', patient: $patient));
        $this->assertSame(3, $packages->restore($package->refresh(), 'Termin otkazan')->sessions_remaining);

        $cancelled = $packages->cancel($package->refresh(), 'Povrat novca');
        $this->assertSame(ClientPackageStatus::Cancelled, $cancelled->status);
        $this->assertSame(0, $cancelled->sessions_remaining);
        $this->assertReason(PackageException::NOT_ACTIVE, fn () => $packages->redeem($package->refresh(), $this->invoice($practice, '30', patient: $patient)));

        $due = $packages->sell($this->offer($practice, 2, '60'), $patient->id);
        $due->forceFill(['expires_at' => now()->subMinute()->utc()])->save();
        $this->assertSame(1, $packages->expireDue());
        $this->assertSame(ClientPackageStatus::Expired, $due->refresh()->status);
    }

    public function test_voucher_and_package_changes_are_audited(): void
    {
        $practice = $this->practice();
        $audit = app(AuditLogger::class);
        $audit->flush();

        $voucher = app(VoucherService::class)->issue($practice['organization']->id, '20.00');
        app(VoucherService::class)->cancel($voucher);
        $package = app(PackageService::class)->sell($this->offer($practice, 2, '60'), $this->patient($practice)->id);
        $audit->flush();

        $this->assertDatabaseHas('access_audit_logs', ['action' => 'voucher.created', 'resource_id' => $voucher->id]);
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'voucher.updated', 'resource_id' => $voucher->id]);
        $this->assertDatabaseHas('access_audit_logs', ['action' => 'clientpackage.created', 'resource_id' => $package->id]);
    }

    public function test_tenant_isolation_vouchers_cannot_be_found_or_used_by_another_business(): void
    {
        $a = $this->practice();
        $voucher = app(VoucherService::class)->issue($a['organization']->id, '40.00');
        $code = $voucher->code;

        $b = $this->practice();
        app(TenantContext::class)->set($b['organization']->id);

        $this->assertNull(app(VoucherService::class)->findByCode($code));
        $this->assertSame(0, Voucher::query()->count());
        $this->assertSame(0, ClientPackage::query()->count());
    }

    public function test_panel_issue_voucher_sell_package_and_redeem_on_invoice_and_roles(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->practice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent Paket');

        Livewire::test(ListVouchers::class)
            ->callAction('issue', ['amount' => '75', 'currency' => 'BAM', 'recipient_name' => 'Sestra'])
            ->assertNotified();
        $voucher = Voucher::query()->sole();
        $this->assertSame('75.00', (string) $voucher->balance);

        Livewire::test(CreateServicePackage::class)
            ->fillForm(['name' => 'Paket 5', 'sessions' => 5, 'price' => '200', 'currency' => 'BAM', 'validity_days' => 365, 'active' => true])
            ->call('create')
            ->assertHasNoFormErrors();
        $offer = ServicePackage::query()->sole();

        Livewire::test(ListServicePackages::class)
            ->callTableAction('sell', $offer, ['patient_identity_id' => $patient->id])
            ->assertNotified(PracticeLang::t('practice.packages.notifications.sold'));
        $package = ClientPackage::query()->sole();

        Livewire::test(ListClientPackages::class)->assertCanSeeTableRecords([$package]);

        $invoice = $this->invoice($practice, '100', patient: $patient);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('redeemVoucher', ['code' => strtolower(VoucherService::format($voucher->code)), 'amount' => '75'])
            ->assertNotified(PracticeLang::t('practice.vouchers.notifications.redeemed'))
            ->callAction('redeemPackage', ['client_package_id' => $package->id])
            ->assertNotified(PracticeLang::t('practice.packages.notifications.redeemed'));
        $this->assertSame(VoucherStatus::Redeemed, $voucher->refresh()->status);
        $this->assertSame(4, $package->refresh()->sessions_remaining);

        $open = $this->invoice($practice, '30', patient: $patient);
        Livewire::test(ViewInvoice::class, ['record' => $open->getRouteKey()])
            ->callAction('redeemVoucher', ['code' => 'NEPOSTOJI', 'amount' => null])
            ->assertNotified(PracticeLang::t('practice.vouchers.notifications.failed'));

        foreach ([[Role::Finance, true], [Role::Reception, false]] as [$role, $allowed]) {
            $this->actAs($this->practice(role: $role));
            $this->assertSame($allowed, VoucherResource::canViewAny(), $role->value);
            $this->assertSame($allowed, ClientPackageResource::canViewAny(), $role->value);
        }
    }

    /**
     * @return Practice
     */
    private function practice(string $plan = 'pro', Role $role = Role::OwnerAdmin): array
    {
        $practice = $this->makeBookablePractice($role);
        app(SubscriptionService::class)->startTrial($practice['organization'], $plan);
        app(TenantContext::class)->set($practice['organization']->id);

        return $practice;
    }

    /**
     * @param  Practice  $practice
     */
    private function patient(array $practice): PatientIdentity
    {
        return $this->makePatient($practice['organization'], 'Klijent '.uniqid());
    }

    /**
     * @param  Practice  $practice
     */
    private function offer(array $practice, int $sessions, string $price, ?Service $service = null): ServicePackage
    {
        return ServicePackage::create([
            'organization_id' => $practice['organization']->id,
            'service_id' => $service?->id,
            'name' => 'Paket '.$sessions,
            'sessions' => $sessions,
            'price' => $price,
            'currency' => 'BAM',
            'validity_days' => 365,
            'active' => true,
        ]);
    }

    /**
     * Izdat racun na iznos (stanje `issued`, bez stavki cjenovnika).
     *
     * @param  Practice  $practice
     */
    private function invoice(array $practice, string $total, string $currency = 'BAM', ?PatientIdentity $patient = null): Invoice
    {
        return Invoice::create([
            'organization_id' => $practice['organization']->id,
            'patient_identity_id' => ($patient ?? $this->patient($practice))->id,
            'status' => InvoiceStatus::Issued,
            'total_amount' => $total,
            'currency' => $currency,
            'issued_at' => CarbonImmutable::now(),
        ]);
    }

    private function assertReason(string $reason, \Closure $action, string $message = ''): void
    {
        try {
            $action();
            $this->fail('Ocekivan izuzetak '.$reason.' '.$message);
        } catch (VoucherException|PackageException $e) {
            $this->assertSame($reason, $e->reason, $message);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Commissions;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Commissions\CommissionCalculator;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Scheduling\BookingService;
use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Filament\Practice\Pages\Commissions;
use App\Filament\Practice\Resources\CommissionRules\CommissionRuleResource;
use App\Models\Appointment;
use App\Models\CommissionRule;
use App\Models\Invoice;
use App\Models\Service;
use App\Support\Authorization\Role;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 004 X14: provizije osoblja (pravila po usluzi/osoblju, obracun po periodu, CSV).
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class CommissionTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
    }

    /**
     * @param  Practice  $practice
     */
    private function completed(array $practice, Service $service, int $hour, string $paid): Appointment
    {
        $patient = $this->makePatient($practice['organization'], 'Klijent '.uniqid());
        $start = CarbonImmutable::now('Europe/Sarajevo')->startOfMonth()->addDays(1)->setTime($hour, 0);
        $appointment = app(BookingService::class)->confirm($service, $practice['location'], $practice['engagement'], $start, $start->addMinutes(30), $patient->id);
        $appointment->forceFill(['status' => AppointmentStatus::Completed])->save();

        if ($paid !== '0') {
            $invoice = Invoice::create([
                'organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'appointment_id' => $appointment->id,
                'status' => InvoiceStatus::Issued, 'total_amount' => $paid, 'currency' => 'BAM', 'issued_at' => now(),
            ]);
            app(CollectPaymentService::class)->collect($invoice, 'cash', $paid);
        }

        return $appointment;
    }

    public function test_percent_fixed_and_specificity_rules_are_calculated_with_period_filter(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->set($practice['organization']->id);
        $other = $this->makeService($practice['organization'], ['name' => 'Bojenje', 'duration_min' => 30]);

        // Zadano 10%, za uslugu "Bojenje" fiksno 5, za osoblje + "Kontrolni pregled" 50%.
        foreach ([
            ['provider_id' => null, 'service_id' => null, 'type' => 'percent', 'value' => '10'],
            ['provider_id' => null, 'service_id' => $other->id, 'type' => 'fixed', 'value' => '5'],
            ['provider_id' => $practice['provider']->id, 'service_id' => $practice['service']->id, 'type' => 'percent', 'value' => '50'],
        ] as $rule) {
            CommissionRule::create($rule + ['organization_id' => $practice['organization']->id]);
        }

        $this->completed($practice, $practice['service'], 9, '40');   // 50% od 40 = 20.00
        $this->completed($practice, $other, 11, '60');                // fiksno 5.00
        $outside = $this->completed($practice, $other, 13, '0');      // bez uplate, fiksno 5.00
        $outside->forceFill(['slot' => new TimeRange(CarbonImmutable::now()->subYear(), CarbonImmutable::now()->subYear()->addHour())])->save();

        $from = CarbonImmutable::now('Europe/Sarajevo')->startOfMonth();
        $report = app(CommissionCalculator::class)->report($from, $from->addMonth(), null, 'Europe/Sarajevo');

        $this->assertCount(2, $report['lines']);
        $this->assertSame(['20.00', '5.00'], array_column($report['lines'], 'commission'));
        $this->assertSame('25.00', $report['summary'][0]['commission']);
        $this->assertSame('100.00', $report['summary'][0]['base']);
        $this->assertSame(2, $report['summary'][0]['appointments']);
    }

    public function test_no_rule_means_zero_and_percent_rounds_half_up(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->set($practice['organization']->id);
        $this->completed($practice, $practice['service'], 9, '33.33');

        $from = CarbonImmutable::now('Europe/Sarajevo')->startOfMonth();
        $this->assertSame('0.00', app(CommissionCalculator::class)->report($from, $from->addMonth())['summary'][0]['commission']);

        CommissionRule::create(['organization_id' => $practice['organization']->id, 'type' => 'percent', 'value' => '15']);
        $this->assertSame('5.00', app(CommissionCalculator::class)->report($from, $from->addMonth())['summary'][0]['commission']); // 4.9995 -> 5.00
    }

    public function test_database_rejects_percent_above_100_and_duplicate_active_scope(): void
    {
        $practice = $this->makeBookablePractice();

        CommissionRule::create(['organization_id' => $practice['organization']->id, 'type' => 'percent', 'value' => '10']);

        $this->expectException(QueryException::class);
        CommissionRule::create(['organization_id' => $practice['organization']->id, 'type' => 'percent', 'value' => '20']);
    }

    public function test_percent_above_100_is_rejected(): void
    {
        $practice = $this->makeBookablePractice();

        $this->expectException(QueryException::class);
        CommissionRule::create(['organization_id' => $practice['organization']->id, 'type' => 'percent', 'value' => '150']);
    }

    public function test_page_and_csv_are_for_billing_managers_only_and_tenant_scoped(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        app(TenantContext::class)->set($practice['organization']->id);
        CommissionRule::create(['organization_id' => $practice['organization']->id, 'type' => 'percent', 'value' => '10']);
        $this->completed($practice, $practice['service'], 9, '50');

        $this->assertTrue(Commissions::canAccess());
        $this->assertTrue(CommissionRuleResource::canViewAny());

        $page = Livewire::test(Commissions::class);
        $page->assertOk();
        $page->assertSee('5,00');
        $page->callAction('export')->assertFileDownloaded();

        $second = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($second);
        app(TenantContext::class)->set($second['organization']->id);
        Livewire::test(Commissions::class)->assertOk()->assertDontSee('5,00');

        $reception = $this->makeBookablePractice(Role::Reception);
        $this->actAs($reception);
        $this->assertFalse(Commissions::canAccess());
    }
}

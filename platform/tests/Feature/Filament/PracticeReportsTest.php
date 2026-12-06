<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\PracticeReport;
use App\Domain\Billing\PriceItemService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\NoShowService;
use App\Filament\Practice\Pages\Reports;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Models\Condition;
use App\Models\PatientIdentity;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-09 — izvjestaji i izvoz za knjigovodju.
 */
final class PracticeReportsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->app->bind(FiscalizationAdapter::class, NullFiscalizationAdapter::class);
    }

    public function test_report_counts_revenue_per_provider_and_no_show_loss(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $item = app(PriceItemService::class)->create($practice['organization'], ['name' => 'Pregled', 'price_type' => 'fixed', 'amount_min' => '50', 'service_id' => $practice['service']->id, 'currency' => 'BAM']);

        $done = $this->bookFor($practice, $this->makePatient($practice['organization'], 'A'), $this->tomorrowAt('09:00'));
        app(AppointmentLifecycleService::class)->start($done);
        app(AppointmentLifecycleService::class)->complete($done);
        $invoice = InvoiceActions::issue(PatientIdentity::query()->findOrFail($done->patient_identity_id), $done, [(string) $item->id]);
        app(CollectPaymentService::class)->collect($invoice, 'cash', '50');

        $missed = $this->bookFor($practice, $this->makePatient($practice['organization'], 'B'), $this->tomorrowAt('11:00'));
        app(NoShowService::class)->markNoShow($missed);

        $report = app(PracticeReport::class)->for(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDays(3));

        $this->assertSame('50.00', $report['revenue']);
        $this->assertSame(1, $report['completed']);
        $this->assertSame(1, $report['no_shows']);
        $this->assertSame('50.00', $report['no_show_loss']);
        $this->assertSame($practice['provider']->display_name, $report['by_provider'][0]['label']);

        $lines = app(PracticeReport::class)->paymentLines(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDays(3), 'Europe/Sarajevo');
        $this->assertCount(1, $lines);
        $this->assertSame('50,00', $lines[0][3]);
        $this->assertStringNotContainsString('A', implode('', array_slice($lines[0], 5, 0)));
    }

    public function test_reports_are_visible_only_with_billing_read(): void
    {
        foreach ([[Role::OwnerAdmin, true], [Role::Finance, true], [Role::Reception, false], [Role::Dentist, false]] as [$role, $allowed]) {
            $practice = $this->makeBookablePractice($role);
            $this->actAs($practice);

            $this->assertSame($allowed, Reports::canAccess(), $role->value);
        }
    }

    public function test_diagnoses_by_icd10_are_aggregated_for_clinical_roles_only(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($practice);
        foreach (['Prvi', 'Drugi'] as $name) {
            Condition::query()->create([
                'organization_id' => $practice['organization']->id,
                'patient_identity_id' => $this->makePatient($practice['organization'], $name)->id,
                'author_provider_id' => $practice['provider']->id,
                'condition_code' => 'K02.1',
                'condition_text' => 'Karijes dentina',
            ]);
        }

        $rows = app(PracticeReport::class)->diagnoses(now()->subDay()->toImmutable(), now()->addDay()->toImmutable());
        $this->assertSame('K02.1', $rows[0]['code']);
        $this->assertSame(2, $rows[0]['count']);
        $this->assertSame(2, $rows[0]['patients']);

        Livewire::test(Reports::class)->assertSee('K02.1');

        $finance = $this->makeBookablePractice(Role::Finance);
        $this->actAs($finance);
        $this->assertFalse((new Reports)->canSeeDiagnoses());
    }
}

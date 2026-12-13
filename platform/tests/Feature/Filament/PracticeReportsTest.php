<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\AppointmentBreakdownReport;
use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\PracticeReport;
use App\Domain\Billing\PriceItemService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\NoShowService;
use App\Filament\Practice\Pages\Reports;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\PatientIdentity;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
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

    public function test_breakdown_counts_appointments_per_service_provider_and_location(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $done = $this->bookFor($practice, $this->makePatient($practice['organization'], 'A'), $this->tomorrowAt('09:00'));
        app(AppointmentLifecycleService::class)->start($done);
        app(AppointmentLifecycleService::class)->complete($done);
        $missed = $this->bookFor($practice, $this->makePatient($practice['organization'], 'B'), $this->tomorrowAt('11:00'));
        app(NoShowService::class)->markNoShow($missed);
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'C'), $this->tomorrowAt('12:00'));

        $from = CarbonImmutable::now()->subDay();
        $to = CarbonImmutable::now()->addDays(3);
        $report = app(AppointmentBreakdownReport::class);

        foreach (['service', 'provider', 'location'] as $dimension) {
            $rows = $report->for($dimension, $from, $to);
            $this->assertCount(1, $rows, $dimension);
            $this->assertSame(3, $rows[0]['total'], $dimension);
            $this->assertSame(1, $rows[0]['completed'], $dimension);
            $this->assertSame(1, $rows[0]['no_show'], $dimension);
            $this->assertSame('33.3', $rows[0]['no_show_rate'], $dimension);
        }

        $this->assertSame($practice['service']->name, $report->for('service', $from, $to)[0]['label']);
        $this->assertSame([], $report->for('service', $from->addYears(2), $to->addYears(2)));

        $this->expectException(InvalidArgumentException::class);
        $report->for('nepoznato', $from, $to);
    }

    public function test_breakdown_is_rendered_and_exported_as_csv(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'A'), $this->tomorrowAt('09:00'));

        /** @var Testable $page */
        $page = Livewire::test(Reports::class);
        $page->set('period', 'this_year');
        $page->assertSee(PracticeLang::t('reports_detail.title_service'));
        $page->assertSee(PracticeLang::t('reports_detail.title_provider'));
        $page->assertSee(PracticeLang::t('reports_detail.title_location'));

        $component = $page->instance();
        $this->assertInstanceOf(Reports::class, $component);
        $response = $component->exportBreakdown();
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringContainsString(PracticeLang::t('reports_detail.dim_service'), $csv);
        $this->assertStringContainsString($practice['service']->name, $csv);
    }
}

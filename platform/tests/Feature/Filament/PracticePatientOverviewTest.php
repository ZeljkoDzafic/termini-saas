<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\PriceItemService;
use App\Domain\Clinical\Patient\PatientOverview;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Widgets\PatientOverviewWidget;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-23 — pregled pacijenta na vrhu kartona.
 */
final class PracticePatientOverviewTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_overview_shows_next_and_last_visit_balance_and_timeline(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Pregled Pacijent');
        $record = $this->recordFor($practice['organization']->id, $patient);

        $past = $this->bookFor($practice, $patient, $this->tomorrowAt('09:00'));
        app(AppointmentLifecycleService::class)->start($past);
        app(AppointmentLifecycleService::class)->complete($past);
        $this->bookFor($practice, $patient, $this->tomorrowAt('13:00'));

        $item = app(PriceItemService::class)->create($practice['organization'], ['name' => 'Pregled', 'price_type' => 'fixed', 'amount_min' => '60', 'currency' => 'BAM']);
        InvoiceActions::issue($patient, $past, [(string) $item->id]);

        $data = app(PatientOverview::class)->for($patient->id, withClinical: true, withBilling: true);
        $this->assertNotNull($data['next']);
        $this->assertNotNull($data['last']);
        $this->assertSame('60.00', $data['balance']);
        $this->assertSame(1, $data['unpaid_invoices']);
        $this->assertNotEmpty($data['timeline']);

        $widget = Livewire::test(PatientOverviewWidget::class, ['record' => $record]);
        $widget->assertSee(PracticeLang::t('practice.patient_overview.next_visit'));
        $widget->assertSee('60,00 KM');
        $widget->assertSee('13:00');
    }

    public function test_reception_does_not_see_balance_or_treatment_plan(): void
    {
        $practice = $this->makeBookablePractice();
        $reception = $this->makeMember($practice['organization'], Role::Reception);
        $practice['user'] = $reception;
        $this->actAs($practice);

        $patient = $this->makePatient($practice['organization'], 'Recepcija Pacijent');
        $record = $this->recordFor($practice['organization']->id, $patient);

        $widget = Livewire::test(PatientOverviewWidget::class, ['record' => $record]);
        $widget->assertSee(PracticeLang::t('practice.patient_overview.next_visit'));
        $widget->assertDontSee(PracticeLang::t('practice.patient_overview.balance'));
        $widget->assertDontSee(PracticeLang::t('practice.patient_overview.treatment_plan'));
    }

    public function test_record_page_renders_overview_widget(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Stranica Pacijent');
        $record = $this->recordFor($practice['organization']->id, $patient);

        $page = Livewire::test(ViewOrganizationPatientRecord::class, ['record' => $record->getRouteKey()]);
        // assertSeeLivewire je Livewire makro (__call), pa ga PHPStan ne vidi kao metodu.
        $page->assertSeeLivewire(PatientOverviewWidget::class); // @phpstan-ignore method.notFound
    }

    private function recordFor(string $organizationId, PatientIdentity $patient): OrganizationPatientRecord
    {
        return OrganizationPatientRecord::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patient->id,
            'local_record_number' => 'REC-'.substr($patient->id, 0, 6),
            'status' => 'active',
            'alerts_summary' => [],
        ]);
    }
}

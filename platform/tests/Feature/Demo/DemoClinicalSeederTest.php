<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Domain\Clinical\Odontogram\OdontogramProjector;
use App\Filament\Practice\Resources\Allergies\AllergyResource;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource;
use App\Filament\Practice\Resources\Conditions\ConditionResource;
use App\Filament\Practice\Resources\Encounters\EncounterResource;
use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Resources\LabOrders\LabOrderResource;
use App\Filament\Practice\Resources\Medications\MedicationResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\PatientIntakes\PatientIntakeResource;
use App\Filament\Practice\Resources\PriceItems\PriceItemResource;
use App\Filament\Practice\Resources\Procedures\ProcedureResource;
use App\Filament\Practice\Resources\TreatmentConsents\TreatmentConsentResource;
use App\Filament\Practice\Resources\TreatmentPlans\TreatmentPlanResource;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DemoClinicalSeeder;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Popunjena demo ordinacija (DemoClinicalSeeder): podaci postoje u svakoj kategoriji, seeder je
 * idempotentan, a vlasnik demo ordinacije moze otvoriti svaku stranicu kartona i odontogram.
 */
final class DemoClinicalSeederTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->forget();
    }

    public function test_demo_practice_is_filled_and_every_page_opens(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoClinicalSeeder::class);
        $this->seed(DemoClinicalSeeder::class);

        $organization = Organization::query()->where('legal_name', 'Demo Osmijeh d.o.o.')->firstOrFail();

        $counts = DB::transaction(function () use ($organization): array {
            app(SetsPostgresTenantVariable::class)->set($organization->id);
            $out = [];
            foreach (['organization_patient_records', 'encounters', 'clinical_notes', 'allergies', 'medications', 'conditions', 'observations', 'tooth_events', 'treatment_plans', 'procedures', 'lab_orders', 'treatment_consents', 'invoices', 'patient_intakes', 'appointments'] as $table) {
                $out[$table] = DB::table($table)->where('organization_id', $organization->id)->count();
            }

            return $out;
        });

        // Drugo pokretanje nije dupliralo kartone.
        $this->assertSame(12, $counts['organization_patient_records']);
        foreach ($counts as $table => $count) {
            $this->assertGreaterThan(0, $count, $table);
        }

        $record = app(TenantContext::class)->runFor($organization->id, fn () => DB::transaction(function () use ($organization): OrganizationPatientRecord {
            app(SetsPostgresTenantVariable::class)->set($organization->id);

            return OrganizationPatientRecord::query()->where('local_record_number', 'DEMO-001')->firstOrFail();
        }));

        $snapshot = app(TenantContext::class)->runFor($organization->id, fn () => DB::transaction(function () use ($organization, $record) {
            app(SetsPostgresTenantVariable::class)->set($organization->id);

            return app(OdontogramProjector::class)->project($record->patient_identity_id, $organization->id);
        }));
        $this->assertNotEmpty($snapshot->entries());
        $this->assertNotEmpty($snapshot->planned());
        $this->assertNotEmpty($snapshot->problems());

        $owner = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->actingAs($owner, 'web');
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $session = ['active_organization_id' => $organization->id];

        $urls = [
            '/practice',
            OrganizationPatientRecordResource::getUrl('index'),
            OrganizationPatientRecordResource::getUrl('view', ['record' => $record]),
            OrganizationPatientRecordResource::getUrl('view-odontogram', ['record' => $record]),
            AppointmentResource::getUrl('index'),
            EncounterResource::getUrl('index'),
            ClinicalNoteResource::getUrl('index'),
            AllergyResource::getUrl('index'),
            MedicationResource::getUrl('index'),
            ConditionResource::getUrl('index'),
            TreatmentPlanResource::getUrl('index'),
            ProcedureResource::getUrl('index'),
            LabOrderResource::getUrl('index'),
            TreatmentConsentResource::getUrl('index'),
            InvoiceResource::getUrl('index'),
            PatientIntakeResource::getUrl('index'),
            PriceItemResource::getUrl('index'),
        ];

        foreach ($urls as $url) {
            $this->withSession($session)->get($url)->assertOk();
        }
    }
}

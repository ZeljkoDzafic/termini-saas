<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Consent\PatientExportService;
use App\Models\AccessAuditLog;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * T406 acceptance (tasks.md): pacijent moze izvesti svoj zapis i vidjeti ko ga je i kad
 * pristupio (`access_audit_logs` filtrirano po `patient_identity_id`); export zahtjev SAM PO SEBI
 * generise audit zapis.
 */
final class PatientExportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        app(TenantContext::class)->forget();
    }

    public function test_export_includes_own_organization_records_and_access_log(): void
    {
        $patient = PatientIdentity::create([]);
        $organization = $this->makeOrganization();

        PracticeRelationship::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'status' => 'active',
        ]);

        OrganizationPatientRecord::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'local_record_number' => 'REC-1',
            'status' => 'active',
            'alerts_summary' => [],
        ]);

        AccessAuditLog::create([
            'occurred_at' => CarbonImmutable::now(),
            'actor_user_id' => null,
            'acting_organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'action' => 'read',
            'resource_type' => 'Encounter',
            'resource_id' => null,
            'purpose' => 'treatment',
            'consent_grant_id' => null,
            'result' => 'success',
            'context' => [],
        ]);

        $bundle = app(PatientExportService::class)->export($patient);

        $this->assertSame($patient->id, $bundle->identity['id']);

        $this->assertCount(1, $bundle->organizationRecords);
        $this->assertSame($organization->id, $bundle->organizationRecords[0]['organization_id']);
        $this->assertSame('REC-1', $bundle->organizationRecords[0]['local_record_number']);

        $accessedByThisOrg = array_filter(
            $bundle->accessLog,
            static fn (array $entry): bool => $entry['acting_organization_id'] === $organization->id && $entry['action'] === 'read',
        );
        $this->assertNotEmpty($accessedByThisOrg);
    }

    public function test_export_request_itself_generates_an_audit_entry(): void
    {
        $patient = PatientIdentity::create([]);

        $before = AccessAuditLog::query()
            ->where('patient_identity_id', $patient->id)
            ->where('action', 'patient.export')
            ->count();

        app(PatientExportService::class)->export($patient);

        $after = AccessAuditLog::query()
            ->where('patient_identity_id', $patient->id)
            ->where('action', 'patient.export')
            ->count();

        $this->assertSame($before + 1, $after);
    }

    /**
     * Export dodaje SVOJ audit red u onu istu listu koju vraca — dokaz da acceptance kriterij
     * "sam po sebi generise audit zapis" nije samo tehnicki upisan negdje u bazu nego stvarno
     * vidljiv pacijentu u istom exportu (drugi poziv, jer je prvi export vec zapisan u medjuvremenu).
     */
    public function test_second_export_shows_previous_export_in_its_own_access_log(): void
    {
        $patient = PatientIdentity::create([]);

        app(PatientExportService::class)->export($patient);
        $secondBundle = app(PatientExportService::class)->export($patient);

        $exportEntries = array_filter(
            $secondBundle->accessLog,
            static fn (array $entry): bool => $entry['action'] === 'patient.export',
        );

        $this->assertNotEmpty($exportEntries);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }
}

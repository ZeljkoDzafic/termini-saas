<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Patient\PilotPatientImporter;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T706 / docs/operations/PILOT-MIGRATION.md § "Format ulaznih podataka" i koraci 1-2: dokazuje
 * na SINTETIČKOM CSV-u (AGENTS.md pravilo 10 — realan izvoz nikad ne dotiče dev) da pilot import
 * validira format, preskače duplikate unutar fajla, preskače dedup kandidate iz baze (nikad
 * automatsko spajanje, US-03), da dry-run ne piše NIŠTA, i da izvještaj/manifest ne nose lične
 * podatke (pravilo 7).
 */
final class PilotImportTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pilot');
        $this->assertNotFalse($path);
        file_put_contents($path, $content);

        return $path;
    }

    private const string HEADER = "legal_name,date_of_birth,national_id,contact,local_record_number\n";

    public function test_dry_run_reports_counts_and_writes_nothing(): void
    {
        $organization = $this->makeOrganization();
        $path = $this->csv(self::HEADER
            ."Amina Hodžić,1990-05-01,1234567890123,+38761111222,K-001\n"
            ."Marko Kovačević,1985-11-20,,marko@example.test,K-002\n"
            .",1990-01-01,,,K-003\n"          // prazan legal_name
            ."Iva Ivić,nepoznato,,,K-004\n"); // datum koji se ne da procitati ni normalizovati

        $identitiesBefore = PatientIdentity::query()->count();

        $report = app(PilotPatientImporter::class)->import($organization->id, $path, dryRun: true);

        $this->assertSame(4, $report->totalRows);
        $this->assertSame(0, $report->imported);
        $this->assertTrue($report->dryRun);
        $this->assertSame([], $report->manifest);
        $this->assertCount(2, $report->invalidRows);
        $this->assertSame(4, $report->invalidRows[0]['row']);
        $this->assertSame(5, $report->invalidRows[1]['row']);

        // Kontrola koja je ranije nedostajala: regionalni zapis datuma ("01.05.1990") NIJE greska
        // nego posao za SourceCsvReader — on ga normalizuje kao dan-prvi, pa red PROLAZI. Test je
        // ranije ocekivao suprotno i padao, jer je pisan kao da importer cita sirovi CSV; cita ga
        // kroz reader, cija je cijela svrha da sredi separator, encoding i format datuma iz
        // TUDJEG izvoza (vidi SourceCsvReaderTest::test_ambiguous_date_is_always_read_as_day_first).
        $sDotted = $this->csv(self::HEADER."Iva Ivić,01.05.1990,,,K-100\n");
        $dottedReport = app(PilotPatientImporter::class)->import($organization->id, $sDotted, dryRun: true);

        $this->assertSame([], $dottedReport->invalidRows);

        // Korak 2 runbooka: "NULA upisa u bazu u ovom koraku".
        $this->assertSame($identitiesBefore, PatientIdentity::query()->count());

        // Pravilo 7: razlozi nevalidnosti ne citiraju sadržaj reda (ime/JMBG/kontakt).
        $serialized = json_encode($report->invalidRows, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Iva', $serialized);
        $this->assertStringNotContainsString('1234567890123', $serialized);
    }

    public function test_real_import_encrypts_and_creates_records_via_registrar(): void
    {
        $organization = $this->makeOrganization();
        $path = $this->csv(self::HEADER."Amina Hodžić,1990-05-01,1234567890123,+38761111222,K-001\n");

        $report = app(PilotPatientImporter::class)->import($organization->id, $path, dryRun: false);

        $this->assertSame(1, $report->imported);
        $this->assertCount(1, $report->manifest);

        $record = OrganizationPatientRecord::withoutTenantScope()
            ->findOrFail($report->manifest[0]['organization_patient_record_id']);
        $identity = PatientIdentity::query()->findOrFail($report->manifest[0]['patient_identity_id']);

        $this->assertSame($organization->id, $record->organization_id);
        $this->assertSame('K-001', $record->local_record_number);
        // Isti šifrovani put kao PatientRegistrar (ne sirovi tekst u koloni).
        $this->assertSame('Amina Hodžić', EncryptedBinary::decrypt($identity->legal_name_enc));
        $this->assertNotNull($identity->national_id_hash);
        $this->assertStringNotContainsString('1234567890123', (string) $identity->national_id_hash);
    }

    public function test_existing_patient_with_same_national_id_is_skipped_as_dedup_candidate(): void
    {
        $organization = $this->makeOrganization();

        // Postojeći pacijent u bazi sa istim JMBG — import NIKAD ne smije sam spojiti (US-03).
        (new PatientRegistrar)->registerGlobalIdentity([
            'legal_name' => 'Amina Hodžić',
            'date_of_birth' => '1990-05-01',
            'national_id' => '1234567890123',
        ]);

        $path = $this->csv(self::HEADER."Amina Hodžić,1990-05-01,1234567890123,,K-001\n");

        $report = app(PilotPatientImporter::class)->import($organization->id, $path, dryRun: false);

        $this->assertSame(0, $report->imported);
        $this->assertCount(1, $report->duplicateCandidates);
        $this->assertSame(2, $report->duplicateCandidates[0]['row']);
        $this->assertSame(1.0, $report->duplicateCandidates[0]['score']);
        // Kandidat se prijavljuje SAMO kao broj reda + skor — bez identiteta kandidata.
        $this->assertArrayNotHasKey('patient_identity_id', $report->duplicateCandidates[0]);
    }

    public function test_duplicate_rows_within_csv_are_skipped(): void
    {
        $organization = $this->makeOrganization();
        $path = $this->csv(self::HEADER
            ."Amina Hodžić,1990-05-01,1234567890123,,K-001\n"
            ."Amina Hodzic,1990-05-01,1234567890123,,K-099\n"  // isti national_id
            ."Marko Kovačević,1985-11-20,,,K-001\n");          // isti local_record_number

        $report = app(PilotPatientImporter::class)->import($organization->id, $path, dryRun: false);

        $this->assertSame(1, $report->imported);
        $this->assertSame([3, 4], $report->duplicateWithinCsv);
    }

    public function test_missing_required_column_fails_before_touching_database(): void
    {
        $organization = $this->makeOrganization();
        $path = $this->csv("legal_name,date_of_birth\nAmina,1990-05-01\n");

        $identitiesBefore = PatientIdentity::query()->count();

        try {
            app(PilotPatientImporter::class)->import($organization->id, $path, dryRun: false);
            $this->fail('Očekivan InvalidArgumentException za nepotpun header.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('national_id', $exception->getMessage());
        }

        $this->assertSame($identitiesBefore, PatientIdentity::query()->count());
    }
}

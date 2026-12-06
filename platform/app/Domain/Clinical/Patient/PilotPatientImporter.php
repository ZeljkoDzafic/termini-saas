<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Clinical\Patient\Import\SourceCsvReader;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * T706 / docs/operations/PILOT-MIGRATION.md § "Format ulaznih podataka" i § "Koraci migracije"
 * (koraci 1, 2 i 6): CSV izvoz starog softvera → patient_identities (šifrovane kolone) +
 * organization_patient_records, isključivo kroz POSTOJEĆI PatientRegistrar (šifrovanje +
 * national_id_hash) i PatientDeduplicator (spec.md US-03: sistem predlaže dupliranja, NIKAD
 * automatski ne spaja).
 *
 * Pravila:
 *  - red sa dedup kandidatom u bazi se u stvarnom režimu PRESKAČE i prijavljuje — odluka o
 *    spajanju je ljudska (korak 3 runbooka, PatientMerger uz eksplicitnu potvrdu), ne import;
 *  - red koji duplira raniji red ISTOG fajla (isti national_id ili local_record_number) se
 *    preskače — "dupli redovi u samom CSV-u" su rubni slučaj iz koraka 1 runbooka;
 *  - dry-run ne piše NIŠTA (korak 2: "NULA upisa u bazu u ovom koraku");
 *  - stvarni režim je jedna transakcija — pad na pola ne ostavlja polovičan tenant (rollback
 *    plan runbooka počinje od import manifesta, a najlakši rollback je onaj koji ne zatreba);
 *  - izvještaj nikad ne sadrži ime/JMBG/kontakt — samo brojeve redova i razloge (pravilo 7).
 *
 * Format (runbook tabela): UTF-8, obavezan header red sa kolonama legal_name, date_of_birth,
 * national_id, contact, local_record_number; datumi YYYY-MM-DD; national_id smije biti prazan.
 */
final class PilotPatientImporter
{
    private const array REQUIRED_COLUMNS = [
        'legal_name', 'date_of_birth', 'national_id', 'contact', 'local_record_number',
    ];

    public function __construct(
        private readonly PatientRegistrar $registrar,
        private readonly PatientDeduplicator $deduplicator,
        private readonly TenantContext $tenantContext,
        private readonly SourceCsvReader $csvReader = new SourceCsvReader,
    ) {}

    /**
     * @param  array<string, string>  $columnMap  rucno mapiranje `kolona u fajlu` -> kanonska
     */
    public function import(string $organizationId, string $csvPath, bool $dryRun, array $columnMap = []): PilotImportReport
    {
        // Fail-fast na nepostojeću organizaciju — bolje odmah nego FK greška usred transakcije.
        Organization::query()->findOrFail($organizationId);

        $rows = $this->parse($csvPath, $columnMap);

        /** @var list<array{row: int, reason: string}> $invalid */
        $invalid = [];
        /** @var list<array{row: int, score: float}> $dedupCandidates */
        $dedupCandidates = [];
        /** @var list<int> $duplicateWithinCsv */
        $duplicateWithinCsv = [];
        /** @var list<array{row: int, data: array{legal_name: string, date_of_birth: string, national_id: ?string, contact: ?string, local_record_number: ?string}}> $importable */
        $importable = [];

        /** @var array<string, true> $seenNationalIds */
        $seenNationalIds = [];
        /** @var array<string, true> $seenRecordNumbers */
        $seenRecordNumbers = [];

        foreach ($rows as $rowNumber => $row) {
            $reason = $this->validate($row);

            if ($reason !== null) {
                $invalid[] = ['row' => $rowNumber, 'reason' => $reason];

                continue;
            }

            $nationalId = trim($row['national_id']) !== '' ? trim($row['national_id']) : null;
            $recordNumber = trim($row['local_record_number']) !== '' ? trim($row['local_record_number']) : null;

            // Dupli red unutar samog fajla — preskoči, čovjek odlučuje šta je od ta dva tačno.
            if (($nationalId !== null && isset($seenNationalIds[$nationalId]))
                || ($recordNumber !== null && isset($seenRecordNumbers[$recordNumber]))) {
                $duplicateWithinCsv[] = $rowNumber;

                continue;
            }

            if ($nationalId !== null) {
                $seenNationalIds[$nationalId] = true;
            }
            if ($recordNumber !== null) {
                $seenRecordNumbers[$recordNumber] = true;
            }

            // Dedup protiv POSTOJEĆE baze — kandidat znači "stani, ljudska odluka" (US-03),
            // bez obzira na režim; u izvještaj ide samo broj reda i skor, nikad identitet.
            $candidates = $this->deduplicator->findCandidates(
                nationalId: $nationalId,
                legalName: trim($row['legal_name']),
                dateOfBirth: trim($row['date_of_birth']),
            );

            if ($candidates !== []) {
                $dedupCandidates[] = ['row' => $rowNumber, 'score' => $candidates[0]->score];

                continue;
            }

            $importable[] = [
                'row' => $rowNumber,
                'data' => [
                    'legal_name' => trim($row['legal_name']),
                    'date_of_birth' => trim($row['date_of_birth']),
                    'national_id' => $nationalId,
                    'contact' => trim($row['contact']) !== '' ? trim($row['contact']) : null,
                    'local_record_number' => $recordNumber,
                ],
            ];
        }

        /** @var list<array{row: int, patient_identity_id: string, organization_patient_record_id: string}> $manifest */
        $manifest = [];

        if (! $dryRun && $importable !== []) {
            $manifest = $this->tenantContext->runFor($organizationId, function () use ($importable, $organizationId): array {
                return DB::transaction(function () use ($importable, $organizationId): array {
                    $manifest = [];

                    foreach ($importable as $entry) {
                        $record = $this->registrar->register(
                            personal: [
                                'legal_name' => $entry['data']['legal_name'],
                                'date_of_birth' => $entry['data']['date_of_birth'],
                                'national_id' => $entry['data']['national_id'],
                                'contact' => $entry['data']['contact'],
                            ],
                            organizationId: $organizationId,
                            localRecordNumber: $entry['data']['local_record_number'],
                        );

                        $manifest[] = [
                            'row' => $entry['row'],
                            'patient_identity_id' => $record->patient_identity_id,
                            'organization_patient_record_id' => $record->id,
                        ];
                    }

                    return $manifest;
                });
            });
        }

        return new PilotImportReport(
            totalRows: count($rows),
            invalidRows: $invalid,
            duplicateCandidates: $dedupCandidates,
            duplicateWithinCsv: $duplicateWithinCsv,
            imported: count($manifest),
            manifest: $manifest,
            dryRun: $dryRun,
        );
    }

    /**
     * @return array<int, array{legal_name: string, date_of_birth: string, national_id: string, contact: string, local_record_number: string}>
     *                                                                                                                                         ključ je broj reda u fajlu (header je red 1, prvi podatkovni red je 2)
     */
    /**
     * Citanje i normalizacija su izdvojeni u `SourceCsvReader` — on rjesava separator, encoding,
     * nazive kolona i format datuma iz TUDJEG izvoza. Ovdje ostaje samo provjera da su sve
     * kanonske kolone stvarno mapirane; bez toga bi red tiho prosao sa praznim `date_of_birth`.
     *
     * @param  array<string, string>  $columnMap
     * @return array<int, array{legal_name: string, date_of_birth: string, national_id: string, contact: string, local_record_number: string}>
     */
    private function parse(string $csvPath, array $columnMap = []): array
    {
        $result = $this->csvReader->read($csvPath, $columnMap);

        $missing = array_diff(self::REQUIRED_COLUMNS, array_values($result['mapping']));

        if ($missing !== []) {
            throw new InvalidArgumentException(sprintf(
                'Kolone nisu mapirane: %s. Nemapirano u fajlu: %s. Mapiraj ih rucno (--map) ili '
                .'preimenuj u izvozu — vidi runbook § Format ulaznih podataka.',
                implode(', ', $missing),
                $result['unmapped'] === [] ? '(nista)' : implode(', ', $result['unmapped']),
            ));
        }

        /** @var array<int, array{legal_name: string, date_of_birth: string, national_id: string, contact: string, local_record_number: string}> $rows */
        $rows = $result['rows'];

        return $rows;
    }

    /**
     * @param  array{legal_name: string, date_of_birth: string, national_id: string, contact: string, local_record_number: string}  $row
     * @return ?string razlog nevalidnosti, ili null kad je red validan — razlog NIKAD ne citira sadržaj reda
     */
    private function validate(array $row): ?string
    {
        if (trim($row['legal_name']) === '') {
            return 'legal_name je prazan';
        }

        $dob = trim($row['date_of_birth']);

        if ($dob === '') {
            return 'date_of_birth je prazan';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) !== 1) {
            return 'date_of_birth nije u YYYY-MM-DD formatu';
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $dob);

        // createFromFormat() na neuspjeh vraca `false` ILI `null`, u zavisnosti od verzije Carbona —
        // zato instanceof, a ne `=== false`: sa samo `=== false` bi neuspjelo parsiranje proslo dalje
        // i format()/isFuture() bi pao TypeError-om usred importa, umjesto da red bude prijavljen kao
        // nevalidan. Provjera MORA biti prije bilo kakvog poziva metode nad rezultatom.
        if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d') !== $dob || $parsed->isFuture()) {
            return 'date_of_birth nije validan kalendarski datum u prošlosti';
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

/**
 * T706 / docs/operations/PILOT-MIGRATION.md § "Format ulaznih podataka": rezultat jednog
 * pilot-import prolaza (dry-run ili stvarnog).
 *
 * NIKAD ne nosi lične podatke pacijenta — samo brojeve redova i razloge (AGENTS.md pravilo 7:
 * izvještaj komande završi u konzolnom logu/CI izlazu, ime/JMBG tamo ne smiju). Za dedup
 * kandidate se čuva samo broj CSV reda i skor, ne identitet kandidata.
 */
final class PilotImportReport
{
    /**
     * @param  int  $totalRows  broj podatkovnih redova u CSV-u (bez headera)
     * @param  list<array{row: int, reason: string}>  $invalidRows  nevalidni redovi sa razlogom (bez sadržaja reda)
     * @param  list<array{row: int, score: float}>  $duplicateCandidates  redovi preskočeni zbog postojećeg dedup kandidata (spec.md US-03: nikad automatsko spajanje)
     * @param  list<int>  $duplicateWithinCsv  redovi koji dupliraju raniji red ISTOG fajla (po national_id ili local_record_number)
     * @param  int  $imported  stvarno upisani pacijenti (0 u dry-run režimu)
     * @param  list<array{row: int, patient_identity_id: string, organization_patient_record_id: string}>  $manifest  ID-jevi upisanih redova — ulaz za rollback plan iz runbooka (prazan u dry-run)
     */
    public function __construct(
        public readonly int $totalRows,
        public readonly array $invalidRows,
        public readonly array $duplicateCandidates,
        public readonly array $duplicateWithinCsv,
        public readonly int $imported,
        public readonly array $manifest,
        public readonly bool $dryRun,
    ) {}
}

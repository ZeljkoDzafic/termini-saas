<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Clinical\Patient\Import\SourceCsvReader;
use App\Domain\Clinical\Patient\PilotPatientImporter;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * T706 / docs/operations/PILOT-MIGRATION.md § "Koraci migracije" (koraci 1, 2 i 6): CLI omotač
 * oko PilotPatientImporter.
 *
 * Izlaz komande NIKAD ne sadrži ime/JMBG/kontakt pacijenta (AGENTS.md pravilo 7 — konzolni izlaz
 * završi u CI logu / terminal scrollbacku) — samo brojevi redova, razlozi i skorovi. Import
 * manifest (ID-jevi upisanih redova, ulaz za rollback plan) se ispisuje kao JSON na stdout da ga
 * operater preusmjeri u fajl VAN repoa; namjerno se ne piše na disk automatski, da ne ostane
 * zaboravljen na app serveru.
 */
final class PilotImportPatients extends Command
{
    protected $signature = 'pilot:import
        {organization : UUID ciljne organizacije (tenant)}
        {csv : Putanja do patients.csv (UTF-8, header obavezan)}
        {--dry-run : Samo validacija i dedup izvještaj — NULA upisa u bazu (korak 2 runbooka)}
        {--map=* : Ručno mapiranje kolone koju auto-detekcija nije prepoznala, oblik "Kolona u fajlu=kanonska_kolona" (može više puta)}
        {--inspect : Samo prikaži prepoznate/neprepoznate kolone i stani — ne čita redove, ne dira bazu}';

    protected $description = 'Pilot migracija pacijenata iz CSV izvoza — kroz PatientRegistrar/PatientDeduplicator, nikad automatsko spajanje.';

    public function handle(PilotPatientImporter $importer): int
    {
        /** @var string $organizationId */
        $organizationId = $this->argument('organization');
        /** @var string $csvPath */
        $csvPath = $this->argument('csv');
        $dryRun = (bool) $this->option('dry-run');

        // `--inspect` je korak 0 runbooka: operater vidi kako je izvoz protumačen PRIJE nego
        // išta dodirne bazu — koji separator, koji encoding, koje kolone su prepoznate. Bez toga
        // se pogrešno mapiranje otkrije tek po uvozu, a tada je već u kartonu.
        if ((bool) $this->option('inspect')) {
            return $this->inspect($csvPath);
        }

        try {
            $report = $importer->import($organizationId, $csvPath, $dryRun, $this->columnMap());
        } catch (InvalidArgumentException $exception) {
            // Poruke iz importera opisuju format/fajl, nikad sadržaj reda — bezbjedne za ispis.
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($dryRun ? 'DRY-RUN — nijedan red nije upisan.' : 'Import završen.');
        $this->line(sprintf('Redova u fajlu: %d', $report->totalRows));
        $this->line(sprintf('Nevalidnih: %d', count($report->invalidRows)));

        foreach ($report->invalidRows as $invalid) {
            $this->line(sprintf('  - red %d: %s', $invalid['row'], $invalid['reason']));
        }

        $this->line(sprintf('Duplikata unutar samog CSV-a (preskočeno): %d', count($report->duplicateWithinCsv)));

        foreach ($report->duplicateWithinCsv as $row) {
            $this->line(sprintf('  - red %d', $row));
        }

        $this->line(sprintf('Dedup kandidata u bazi (preskočeno — traži ljudsku odluku, korak 3 runbooka): %d', count($report->duplicateCandidates)));

        foreach ($report->duplicateCandidates as $candidate) {
            $this->line(sprintf('  - red %d (skor %.2f)', $candidate['row'], $candidate['score']));
        }

        $this->line(sprintf('Upisano: %d', $report->imported));

        if (! $dryRun && $report->manifest !== []) {
            $this->line('Import manifest (sačuvaj VAN repoa — ulaz za rollback plan):');
            $this->line((string) json_encode($report->manifest, JSON_PRETTY_PRINT));
        }

        return self::SUCCESS;
    }

    /**
     * Korak 0: kako je izvoz protumačen. Ispisuje SAMO nazive kolona i tehnički dijalekt —
     * nijedan red, dakle nijedan podatak pacijenta (pravilo 7).
     */
    private function inspect(string $csvPath): int
    {
        try {
            $inspection = app(SourceCsvReader::class)->inspect($csvPath);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Prepoznate kolone:');

        foreach ($inspection['mapping'] as $source => $canonical) {
            $this->line(sprintf('  %-30s → %s', $source, $canonical));
        }

        if ($inspection['unmapped'] !== []) {
            $this->newLine();
            $this->warn('Neprepoznate kolone (ignorišu se pri uvozu):');

            foreach ($inspection['unmapped'] as $column) {
                $this->line('  '.$column);
            }
        }

        if ($inspection['missing'] !== []) {
            $this->newLine();
            $this->error('Nedostaju obavezne kolone: '.implode(', ', $inspection['missing']));
            $this->line('Mapiraj ih: --map="Naziv u fajlu=kanonska_kolona" (može više puta).');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Sve obavezne kolone su mapirane — sljedeći korak je --dry-run.');

        return self::SUCCESS;
    }

    /**
     * `--map="Ime pacijenta=legal_name"` → `['Ime pacijenta' => 'legal_name']`.
     *
     * @return array<string, string>
     */
    private function columnMap(): array
    {
        $map = [];

        /** @var list<string> $options */
        $options = (array) $this->option('map');

        foreach ($options as $option) {
            $parts = explode('=', $option, 2);

            if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
                continue;
            }

            $map[trim($parts[0])] = trim($parts[1]);
        }

        return $map;
    }
}

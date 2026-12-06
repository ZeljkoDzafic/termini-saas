<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Odrzavanje mjesecnih particija `access_audit_logs` (migracija 0001_01_01_000011 je rucno
 * kreirala particije samo do 2026-10) — zatvara operativnu stavku iz
 * docs/operations/DEPLOYMENT.md § Release gate ("potrebna je scheduled komanda ili pg_partman").
 *
 * ZASTO UNAPRIJED: bez particije za tekuci mjesec red upada u `access_audit_logs_default`
 * (sigurnosna mreza, INSERT ne puca) — ali PostgreSQL NE DOZVOLJAVA da se kasnije kreira
 * mjesecna particija za opseg za koji default vec drzi redove ("partition constraint would be
 * violated"), pa vadjenje iz defaulta znaci rucni detach/preseljenje. Zato scheduled pokretanje
 * (dnevno u routes/console.php) uvijek odrzava tekuci + sljedeci mjesec, i grESKA pri kreiranju
 * se tretira kao alarm, ne kao tihi nastavak.
 *
 * Ustav §4 (append-only): jedino sto ova komanda radi nad postojecim podacima je NISTA — samo
 * CREATE TABLE IF NOT EXISTS novih particija + isti REVOKE UPDATE/DELETE koji migracija radi
 * nad parentom (napomena u migraciji: privilegije se NE prenose automatski na kasnije kreirane
 * particije, REVOKE se mora ponoviti nad svakom novom).
 */
final class EnsureAuditLogPartitions extends Command
{
    protected $signature = 'audit:ensure-partitions
        {--months=2 : Koliko mjeseci pokriti, ukljucujuci tekuci (2 = tekuci + sljedeci)}';

    protected $description = 'Kreira nedostajuce mjesecne particije access_audit_logs (tekuci + naredni mjeseci)';

    public function handle(): int
    {
        $monthsOption = $this->option('months');
        $months = max(2, is_numeric($monthsOption) ? (int) $monthsOption : 2);

        $start = CarbonImmutable::now()->startOfMonth();
        $failures = 0;

        for ($offset = 0; $offset < $months; $offset++) {
            $from = $start->addMonths($offset);
            $to = $from->addMonth();
            // Ime i granice dolaze ISKLJUCIVO iz Carbon aritmetike (nikad iz korisnickog unosa),
            // pa je sprintf u DDL bezbjedan — bind parametri u DDL-u ionako ne postoje.
            $partition = sprintf('access_audit_logs_%s', $from->format('Y_m'));

            try {
                DB::statement(sprintf(
                    "CREATE TABLE IF NOT EXISTS %s PARTITION OF access_audit_logs FOR VALUES FROM ('%s') TO ('%s')",
                    $partition,
                    $from->toDateString(),
                    $to->toDateString(),
                ));
                DB::statement(sprintf('REVOKE UPDATE, DELETE ON %s FROM PUBLIC', $partition));
                $this->line($partition.' OK');
            } catch (\Throwable $failure) {
                // Najvjerovatniji uzrok: default particija vec drzi redove ovog opsega (particija
                // nije kreirana na vrijeme). To se NE rjesava automatski — vidi klasni komentar.
                $failures++;
                $this->error(sprintf('%s: %s', $partition, $failure::class));
                report($failure);
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}

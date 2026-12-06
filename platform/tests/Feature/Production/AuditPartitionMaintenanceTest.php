<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `audit:ensure-partitions` (DEPLOYMENT.md § Release gate, Ustav §4): mjesecne particije
 * `access_audit_logs` moraju postojati unaprijed, kreiranje je idempotentno, a novi red sa
 * occurred_at u novokreiranom mjesecu zavrsava u imenovanoj particiji — NE u
 * `access_audit_logs_default` sigurnosnoj mrezi (odakle se kasnije ne moze izvuci bez rucnog
 * detach-a, vidi komentar u komandi).
 *
 * DDL u PostgreSQL-u je transakcioni pa DatabaseTransactions uredno poništi i kreirane
 * particije — test ne ostavlja trag u dijeljenoj test bazi.
 */
final class AuditPartitionMaintenanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_command_creates_future_partitions_idempotently_and_rows_land_in_them(): void
    {
        // 6 mjeseci unaprijed garantovano prelazi preko rucno kreiranih particija iz migracije
        // 0001_01_01_000011 (do 2026-10) bez obzira na danasnji datum unutar 2026.
        $this->artisanCommand('audit:ensure-partitions', ['--months' => 6])->assertSuccessful();

        $lastMonth = CarbonImmutable::now()->startOfMonth()->addMonths(5);
        $partition = 'access_audit_logs_'.$lastMonth->format('Y_m');

        $this->assertTrue($this->partitionExists($partition), $partition.' mora postojati nakon komande.');

        // Idempotentnost: drugi prolaz nista ne rusi.
        $this->artisanCommand('audit:ensure-partitions', ['--months' => 6])->assertSuccessful();

        // Red iz tog mjeseca zavrsava u imenovanoj particiji, ne u default sigurnosnoj mrezi.
        DB::table('access_audit_logs')->insert([
            'occurred_at' => $lastMonth->addDays(10),
            'action' => 'test.partition_probe',
            'resource_type' => 'test',
            'result' => 'allowed',
            'context' => '{}',
        ]);

        /** @var object{partition: string}|null $row */
        $row = DB::selectOne(
            'SELECT tableoid::regclass::text AS partition FROM access_audit_logs WHERE action = ?',
            ['test.partition_probe'],
        );

        $this->assertNotNull($row);
        $this->assertSame($partition, $row->partition);
    }

    private function partitionExists(string $name): bool
    {
        $row = DB::selectOne(
            "SELECT 1 AS ok FROM pg_inherits
             JOIN pg_class child ON child.oid = pg_inherits.inhrelid
             WHERE pg_inherits.inhparent = 'access_audit_logs'::regclass AND child.relname = ?",
            [$name],
        );

        return $row !== null;
    }
}

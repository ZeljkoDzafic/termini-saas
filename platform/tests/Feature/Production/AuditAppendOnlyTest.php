<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ustav §4 / AGENTS.md pravilo 3: vec upisan audit red se ne mijenja i ne brise.
 *
 * Ovo je test SIROVOG SQL puta, namjerno mimo `AccessAuditLog` modela (koji vec baca
 * LogicException na update/delete). Model stiti samo Eloquent put — `DB::table(...)`, sirovi upit
 * iz komande, ili `psql` iz produkcijskog terminala ga zaobilaze. Garancija mora biti u bazi.
 *
 * Sto je posebno vazno otkad aplikacija radi kao rola koja je VLASNIK tabela
 * (DEPLOYMENT.md § Jedna aplikaciona rola): `REVOKE UPDATE, DELETE ... FROM PUBLIC` iz migracije
 * 11 na vlasnika ne djeluje, pa garanciju nosi trigger iz migracije 21. Test se pokrece i u CI-ju,
 * gdje je DB korisnik superuser — trigger vazi i tada, za razliku od privilegija.
 */
final class AuditAppendOnlyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_raw_update_on_audit_log_is_rejected_by_the_database(): void
    {
        $this->insertAuditRow('audit.append_only.update_probe');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/append-only/');

        DB::statement("UPDATE access_audit_logs SET action = 'tampered' WHERE action = 'audit.append_only.update_probe'");
    }

    public function test_raw_delete_on_audit_log_is_rejected_by_the_database(): void
    {
        $this->insertAuditRow('audit.append_only.delete_probe');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/append-only/');

        DB::statement("DELETE FROM access_audit_logs WHERE action = 'audit.append_only.delete_probe'");
    }

    public function test_insert_still_works(): void
    {
        // Kontrola: trigger smije blokirati samo UPDATE i DELETE. Da blokira i INSERT, cijeli
        // audit bi stao — a to bi se vidjelo tek u produkciji, jer se audit pise asinhrono.
        $action = 'audit.append_only.insert_probe';
        $this->insertAuditRow($action);

        $this->assertSame(1, DB::table('access_audit_logs')->where('action', $action)->count());
    }

    private function insertAuditRow(string $action): void
    {
        // Bez `id`: kolona je `GENERATED ALWAYS AS IDENTITY`, pa je eksplicitna vrijednost odbijena.
        DB::table('access_audit_logs')->insert([
            'occurred_at' => now(),
            'action' => $action,
            'resource_type' => 'test',
            'result' => 'allowed',
            'context' => '{}',
        ]);
    }
}

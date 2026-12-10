<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `deploy:check` je release gate iz docs/operations/DEPLOYMENT.md pretvoren u komandu (Coolify
 * terminal, nakon deploya).
 *
 * Test okruzenje je NAMJERNO okruzenje u kojem gate mora PASTI: `phpunit.xml` vozi APP_ENV=testing,
 * CACHE_STORE=array, QUEUE_CONNECTION=sync, a DB korisnik (`termini`) je superuser — dakle tacno
 * onaj slucaj koji DEPLOYMENT.md § Jedna aplikaciona rola opisuje kao produkcijski blocker.
 * Gate koji bi ovdje prosao ne bi provjeravao nista.
 */
final class DeployCheckTest extends TestCase
{
    public function test_gate_fails_when_application_role_bypasses_rls(): void
    {
        // Preduslov testa, ne tvrdnja o produkciji: lokalna/CI rola JESTE superuser jer je
        // kreirana kroz POSTGRES_USER (docker-compose.yml). Ako se to ikad promijeni, ovaj test
        // treba prilagoditi — zato je eksplicitan, a ne pretpostavljen.
        /** @var object{rolsuper: bool}|null $role */
        $role = DB::selectOne('SELECT rolsuper FROM pg_roles WHERE rolname = current_user');
        $this->assertNotNull($role);
        $this->assertTrue($role->rolsuper, 'Test pretpostavlja superuser rolu u test okruzenju.');

        $this->artisanCommand('deploy:check')
            ->expectsOutputToContain('NIJE superuser')
            ->assertFailed();
    }

    public function test_gate_confirms_row_level_security_is_enabled_on_clinical_tables(): void
    {
        // Isti upit koji komanda koristi — dokaz da RLS dio gate-a cita STVARNE metapodatke baze,
        // a ne staticku listu. Da migracija 0001_01_01_000013 ikad prestane raditi, ovo pada.
        /** @var list<object{relname: string, relrowsecurity: bool, relforcerowsecurity: bool, policies: int}> $rows */
        $rows = DB::select("
            SELECT c.relname, c.relrowsecurity, c.relforcerowsecurity,
                   (SELECT count(*) FROM pg_policy p WHERE p.polrelid = c.oid) AS policies
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = current_schema()
              AND c.relname IN ('organization_patient_records', 'documents', 'appointments')
        ");

        $this->assertCount(3, $rows);

        foreach ($rows as $row) {
            $this->assertTrue($row->relrowsecurity, $row->relname.' nema ENABLE ROW LEVEL SECURITY.');
            $this->assertTrue($row->relforcerowsecurity, $row->relname.' nema FORCE ROW LEVEL SECURITY.');
            $this->assertGreaterThan(0, (int) $row->policies, $row->relname.' nema nijednu politiku.');
        }
    }

    public function test_gate_reports_privacy_jobs_as_scheduled_and_warns_about_open_decisions(): void
    {
        config(['auth.owner_totp_required' => false, 'retention.apply' => false]);

        $this->artisanCommand('deploy:check')
            ->expectsOutputToContain('accounts:process-deletions je u rasporedu')
            ->expectsOutputToContain('documents:retention-review je u rasporedu')
            ->expectsOutputToContain('clients:recall-invites je u rasporedu')
            ->expectsOutputToContain('STAFF_OWNER_TOTP_REQUIRED nije ukljucen')
            ->expectsOutputToContain('RETENTION_APPLY=false')
            ->run();
    }
}

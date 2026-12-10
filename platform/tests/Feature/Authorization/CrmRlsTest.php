<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Organization;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RLS na CRM tabelama pod ne-privilegovanom DB rolom: bez tenant parametra 0 redova, sa njim samo
 * redovi tog biznisa, a upis u tudji biznis pada.
 */
final class CrmRlsTest extends TestCase
{
    private const ROLE = 'termini_crm_rls_test';

    private const PASSWORD = 'rls-test-only';

    private const CONNECTION = 'pgsql_crm_rls_test';

    /** @var list<string> */
    private array $organizationIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $role = self::ROLE;
        $password = self::PASSWORD;
        DB::unprepared(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE {$role} LOGIN PASSWORD '{$password}';
                END IF;
            END
            \$\$;
            ALTER ROLE {$role} PASSWORD '{$password}' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
            GRANT USAGE ON SCHEMA public TO {$role};
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$role};
        SQL);

        /** @var array<string, mixed> $base */
        $base = config('database.connections.pgsql');
        config(['database.connections.'.self::CONNECTION => [...$base, 'username' => self::ROLE, 'password' => self::PASSWORD]]);
        DB::purge(self::CONNECTION);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);

        foreach ($this->organizationIds as $id) {
            foreach (['client_segments', 'client_tags', 'crm_settings'] as $table) {
                DB::delete("DELETE FROM {$table} WHERE organization_id = ?", [$id]);
            }

            DB::delete('DELETE FROM organizations WHERE id = ?', [$id]);
        }

        parent::tearDown();
    }

    public function test_crm_tables_are_tenant_isolated_at_database_level(): void
    {
        $a = $this->organization();
        $b = $this->organization();

        foreach ([$a, $b] as $org) {
            DB::table('client_tags')->insert(['organization_id' => $org, 'name' => 'Tag '.$org]);
            DB::table('client_segments')->insert(['organization_id' => $org, 'name' => 'Seg '.$org]);
            DB::table('crm_settings')->insert(['organization_id' => $org]);
        }

        $conn = DB::connection(self::CONNECTION);
        $conn->select("SELECT set_config('termini.organization_id', '', false)");

        foreach (['client_tags', 'client_segments', 'crm_settings'] as $table) {
            $this->assertSame(0, $this->rows($conn, $table), "{$table}: bez parametra nema redova");
        }

        $conn->select("SELECT set_config('termini.organization_id', ?, false)", [$a]);

        foreach (['client_tags', 'client_segments', 'crm_settings'] as $table) {
            $this->assertSame(1, $this->rows($conn, $table), "{$table}: tenant A vidi samo svoj red");
        }

        $this->expectException(QueryException::class);
        $conn->insert('INSERT INTO client_tags (organization_id, name) VALUES (?, ?)', [$b, 'upis u tudji biznis']);
    }

    private function organization(): string
    {
        $organization = Organization::create(['legal_name' => 'CRM RLS '.uniqid(), 'public_name' => 'CRM RLS', 'country_code' => 'BA']);
        $this->organizationIds[] = $organization->id;

        return $organization->id;
    }

    private function rows(Connection $conn, string $table): int
    {
        return count($conn->select("SELECT 1 FROM {$table}"));
    }
}

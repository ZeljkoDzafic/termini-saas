<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Organization;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RLS na booking_links pod ne-privilegovanom DB rolom (superuser zaobilazi RLS, pa bi test pod
 * `termini` rolom uvijek "prosao"): bez parametara 0 redova, sa tenant parametrom samo svoji
 * redovi, sa kodom (anoniman posjetilac) samo red cijeg koda poznaje, a upis u tudji tenant pada.
 */
final class BookingLinkRlsTest extends TestCase
{
    private const ROLE = 'termini_links_rls_test';

    private const PASSWORD = 'rls-test-only';

    private const CONNECTION = 'pgsql_links_rls_test';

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
            DB::delete('DELETE FROM booking_links WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM locations WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$id]);
        }

        parent::tearDown();
    }

    public function test_rls_isolates_links_by_tenant_and_by_known_code(): void
    {
        [$orgA, $codeA] = $this->seedLink('aaaaaaaa');
        [$orgB, $codeB] = $this->seedLink('bbbbbbbb');
        $conn = DB::connection(self::CONNECTION);

        $conn->select("SELECT set_config('termini.organization_id', '', false), set_config('termini.booking_link_code', '', false)");
        $this->assertSame(0, $this->rowCount($conn), 'bez parametara nema redova');

        $conn->select("SELECT set_config('termini.organization_id', ?, false)", [$orgA]);
        $this->assertSame([$codeA], $this->codes($conn), 'tenant A vidi samo svoj link');

        $conn->select("SELECT set_config('termini.organization_id', '', false), set_config('termini.booking_link_code', ?, false)", [$codeB]);
        $this->assertSame([$codeB], $this->codes($conn), 'posjetilac sa kodom vidi samo taj red');

        $conn->select("SELECT set_config('termini.booking_link_code', 'unknown1', false)");
        $this->assertSame(0, $this->rowCount($conn));

        // Kod daje samo SELECT: upis i izmjena preko code_lookup politike nisu moguci.
        $conn->select("SELECT set_config('termini.booking_link_code', ?, false)", [$codeB]);
        $this->assertSame(0, $conn->update('UPDATE booking_links SET click_count = 99 WHERE code = ?', [$codeB]));

        $conn->select("SELECT set_config('termini.organization_id', ?, false), set_config('termini.booking_link_code', '', false)", [$orgA]);
        $this->expectException(QueryException::class);
        $conn->insert('INSERT INTO booking_links (organization_id, location_id, code, label) VALUES (?, (SELECT id FROM locations WHERE organization_id = ? LIMIT 1), ?, ?)', [$orgB, $orgB, 'cccccccc', 'tudji']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function seedLink(string $code): array
    {
        $org = Organization::create(['legal_name' => 'Links RLS '.uniqid(), 'public_name' => 'Links RLS', 'country_code' => 'BA']);
        $this->organizationIds[] = $org->id;
        $locationId = (string) DB::table('locations')->insertGetId(['organization_id' => $org->id, 'name' => 'L', 'timezone' => 'Europe/Sarajevo', 'address' => '{}'], 'id');
        DB::table('booking_links')->insert(['organization_id' => $org->id, 'location_id' => $locationId, 'code' => $code, 'label' => 'x']);

        return [$org->id, $code];
    }

    private function rowCount(Connection $conn): int
    {
        return count($conn->select('SELECT id FROM booking_links'));
    }

    /**
     * @return list<string>
     */
    private function codes(Connection $conn): array
    {
        $codes = [];

        foreach ($conn->select('SELECT code FROM booking_links ORDER BY code') as $row) {
            $codes[] = is_object($row) && isset($row->code) && is_string($row->code) ? $row->code : '';
        }

        return $codes;
    }
}

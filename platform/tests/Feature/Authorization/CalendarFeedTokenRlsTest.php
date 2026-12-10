<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Organization;
use App\Models\Provider;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RLS na calendar_feed_tokens pod ne-privilegovanom DB rolom: bez parametara 0 redova, sa tenant
 * parametrom samo svoji, sa hashom tokena (anonimni kalendarski klijent) samo taj red i samo za citanje.
 */
final class CalendarFeedTokenRlsTest extends TestCase
{
    private const ROLE = 'termini_feed_rls_test';

    private const PASSWORD = 'rls-test-only';

    private const CONNECTION = 'pgsql_feed_rls_test';

    /** @var list<string> */
    private array $organizationIds = [];

    /** @var list<string> */
    private array $providerIds = [];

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
            DB::delete('DELETE FROM calendar_feed_tokens WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$id]);
        }

        foreach ($this->providerIds as $id) {
            DB::delete('DELETE FROM providers WHERE id = ?', [$id]);
        }

        parent::tearDown();
    }

    public function test_feed_tokens_are_isolated_by_tenant_and_readable_only_by_known_hash(): void
    {
        $hashA = hash('sha256', 'a-token');
        $hashB = hash('sha256', 'b-token');
        $orgA = $this->seedToken($hashA);
        $orgB = $this->seedToken($hashB);
        $conn = DB::connection(self::CONNECTION);

        $conn->select("SELECT set_config('termini.organization_id', '', false), set_config('termini.calendar_feed_token_hash', '', false)");
        $this->assertSame([], $this->hashes($conn), 'bez parametara nema redova');

        $conn->select("SELECT set_config('termini.organization_id', ?, false)", [$orgA]);
        $this->assertSame([$hashA], $this->hashes($conn));

        $conn->select("SELECT set_config('termini.organization_id', '', false), set_config('termini.calendar_feed_token_hash', ?, false)", [$hashB]);
        $this->assertSame([$hashB], $this->hashes($conn), 'anonimni klijent vidi samo red cijeg hasha poznaje');
        $this->assertSame(0, $conn->update('UPDATE calendar_feed_tokens SET revoked_at = now() WHERE token_hash = ?', [$hashB]), 'hash daje samo citanje');

        $conn->select("SELECT set_config('termini.organization_id', ?, false), set_config('termini.calendar_feed_token_hash', '', false)", [$orgA]);
        $this->expectException(QueryException::class);
        $conn->insert('INSERT INTO calendar_feed_tokens (organization_id, provider_id, token_hash, label) VALUES (?, (SELECT provider_id FROM calendar_feed_tokens WHERE organization_id = ? LIMIT 1), ?, ?)', [$orgB, $orgA, hash('sha256', 'x'), 'tudji']);
    }

    private function seedToken(string $hash): string
    {
        $org = Organization::create(['legal_name' => 'Feed RLS '.uniqid(), 'public_name' => 'Feed RLS', 'country_code' => 'BA']);
        $provider = Provider::create(['display_name' => 'Feed Test']);
        $this->organizationIds[] = $org->id;
        $this->providerIds[] = $provider->id;
        DB::table('calendar_feed_tokens')->insert(['organization_id' => $org->id, 'provider_id' => $provider->id, 'token_hash' => $hash, 'label' => 'x']);

        return $org->id;
    }

    /**
     * @return list<string>
     */
    private function hashes(Connection $conn): array
    {
        $hashes = [];

        foreach ($conn->select('SELECT token_hash FROM calendar_feed_tokens ORDER BY token_hash') as $row) {
            $hashes[] = is_object($row) && isset($row->token_hash) && is_string($row->token_hash) ? $row->token_hash : '';
        }

        return $hashes;
    }
}

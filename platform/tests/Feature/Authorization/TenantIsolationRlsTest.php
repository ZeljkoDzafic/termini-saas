<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\TestCase;

/**
 * Dokazuje da PostgreSQL Row Level Security (migracija 0001_01_01_000013, ADR-0007) STVARNO
 * izoluje tenante — bez Eloquent global scope-a, kroz sirovi SQL.
 *
 * Zasto odvojen fajl od TenantIsolationTest:
 *
 *   1. NE koristi DatabaseTransactions. RLS test mora otvoriti sopstvenu konekciju pod drugom
 *      DB rolom; ta konekcija ne vidi redove upisane unutar nezavrsene transakcije glavne
 *      konekcije, pa se podaci moraju stvarno commit-ovati i rucno pospremiti u tearDown().
 *
 *   2. Koristi ZASEBNU DB ROLU. Ovo je sustinski dio testa, ne tehnikalija:
 *      `docker-compose.yml` kreira `dentalhub` kao POSTGRES_USER, sto ga cini SUPERUSEROM sa
 *      `rolbypassrls = true`. Superuser i svaka rola sa BYPASSRLS zaobilaze RLS u potpunosti —
 *      cak i uz `FORCE ROW LEVEL SECURITY` (koji rjesava samo slucaj vlasnika tabele). Test koji
 *      bi RLS provjeravao kao `dentalhub` uvijek bi "prosao" tako da vidi SVE redove, i time
 *      lazno potvrdio zastitu koje nema.
 *
 *      Zato test kreira ne-privilegovanu rolu (NOSUPERUSER, NOBYPASSRLS), povezuje se kao ona i
 *      tek onda provjerava RLS. To je i rola pod kojom aplikacija MORA raditi u produkciji —
 *      vidi docs/operations/DEPLOYMENT.md § "Aplikaciona DB rola i RLS".
 */
final class TenantIsolationRlsTest extends TestCase
{
    private const ROLE = 'dentalhub_rls_test';

    private const ROLE_PASSWORD = 'rls-test-only';

    private const CONNECTION = 'pgsql_rls_test';

    /** @var list<string> */
    private array $createdOrganizationIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createRestrictedRole();
        $this->registerRestrictedConnection();
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);

        // Podaci su commit-ovani (bez DatabaseTransactions), pa se ciste eksplicitno.
        foreach ($this->createdOrganizationIds as $organizationId) {
            DB::delete('DELETE FROM organization_patient_records WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM locations WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$organizationId]);
        }

        $this->createdOrganizationIds = [];

        parent::tearDown();
    }

    /**
     * Ovo je nalaz, ne samo provjera: ako aplikacija radi kao superuser ili rola sa BYPASSRLS,
     * sve RLS politike su dekorativne. Test to eksplicitno tvrdi da regresija ne prodje tiho.
     */
    public function test_application_role_must_not_bypass_rls(): void
    {
        /** @var object{rolsuper: bool, rolbypassrls: bool} $role */
        $role = DB::connection(self::CONNECTION)->selectOne(
            'SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user'
        );

        $this->assertFalse(
            (bool) $role->rolsuper,
            'Aplikaciona rola ne smije biti superuser — superuser zaobilazi RLS u potpunosti.'
        );
        $this->assertFalse(
            (bool) $role->rolbypassrls,
            'Aplikaciona rola ne smije imati BYPASSRLS — RLS politike bi bile bez ikakvog efekta.'
        );
    }

    public function test_rls_hides_other_tenant_rows_in_raw_sql(): void
    {
        [$organizationA, $organizationB, $recordA, $recordB] = $this->seedTwoTenants();

        $connection = DB::connection(self::CONNECTION);

        // set_config(..., false) = session-scoped, sto je ovdje ispravno jer test drzi jednu
        // konekciju i sam je zatvara. ResolveTenant u aplikaciji koristi transakcijski scope —
        // vidi tests/Feature/Authorization/TenantIsolationTest za taj put.
        $connection->select('SELECT set_config(?, ?, false)', ['dentalhub.organization_id', $organizationA->id]);

        /** @var list<object{id: string}> $rows */
        $rows = $connection->select('SELECT id FROM organization_patient_records');
        $ids = array_map(static fn (object $row): string => (string) $row->id, $rows);

        $this->assertContains($recordA->id, $ids, 'RLS je sakrio sopstveni red tenanta A.');
        $this->assertNotContains(
            $recordB->id,
            $ids,
            'Red tenanta B je vidljiv pod RLS kontekstom tenanta A — Ustav §3 povreda.'
        );
    }

    /**
     * Najvazniji slucaj: kada tenant kontekst NIJE postavljen, upit mora vratiti NULA redova.
     * Politika iz migracije 13 poredi `organization_id = current_setting(...)::uuid`; ako
     * varijabla nije postavljena, `current_setting(..., true)` vraca NULL, poredjenje je NULL
     * (ne TRUE), i nijedan red ne prolazi. Suprotno ponasanje (vidi sve) bio bi tihi fail-open.
     */
    public function test_rls_returns_zero_rows_when_tenant_variable_is_not_set(): void
    {
        $this->seedTwoTenants();

        // Slucaj 1: varijabla NIKAD nije postavljena na ovoj konekciji — current_setting vraca NULL.
        $freshConnection = DB::connection(self::CONNECTION);

        /** @var list<object> $neverSetRows */
        $neverSetRows = $freshConnection->select('SELECT id FROM organization_patient_records');

        $this->assertCount(
            0,
            $neverSetRows,
            'Bez ikad postavljenog tenant konteksta RLS mora vratiti 0 redova, nikad sve redove (fail-closed).'
        );

        // Slucaj 2: varijabla je postavljena pa resetovana na prazan string — current_setting
        // vraca '' (ne NULL). Bez NULLIF-a u politici ovo bi bacilo
        // "invalid input syntax for type uuid" i vratilo 500 umjesto praznog rezultata.
        $freshConnection->select('SELECT set_config(?, ?, false)', ['dentalhub.organization_id', '']);

        /** @var list<object> $resetRows */
        $resetRows = $freshConnection->select('SELECT id FROM organization_patient_records');

        $this->assertCount(
            0,
            $resetRows,
            'Resetovan tenant kontekst (prazan string) mora vratiti 0 redova, ne bacati gresku.'
        );
    }

    public function test_rls_blocks_insert_into_another_tenant(): void
    {
        [$organizationA, $organizationB] = $this->seedTwoTenants();

        $connection = DB::connection(self::CONNECTION);
        $connection->select('SELECT set_config(?, ?, false)', ['dentalhub.organization_id', $organizationA->id]);

        // WITH CHECK dio politike mora odbiti upis u tudji tenant.
        $this->expectException(QueryException::class);

        $connection->insert(
            'INSERT INTO organization_patient_records (organization_id, patient_identity_id)
             SELECT ?, patient_identity_id FROM organization_patient_records LIMIT 1',
            [$organizationB->id]
        );
    }

    /**
     * @return array{0: Organization, 1: Organization, 2: OrganizationPatientRecord, 3: OrganizationPatientRecord}
     */
    private function seedTwoTenants(): array
    {
        $factory = new TenantOwnedRowFactory;

        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $recordA = $factory->create(OrganizationPatientRecord::class, $organizationA->id);
        $recordB = $factory->create(OrganizationPatientRecord::class, $organizationB->id);
        // TenantOwnedRowFactory::create() vraca generican Model — ovdje je poznato da je
        // konkretan tip uvijek OrganizationPatientRecord (proslijedjen OrganizationPatientRecord::class).
        assert($recordA instanceof OrganizationPatientRecord);
        assert($recordB instanceof OrganizationPatientRecord);

        app(TenantContext::class)->forget();

        return [$organizationA, $organizationB, $recordA, $recordB];
    }

    private function makeOrganization(): Organization
    {
        $organization = Organization::create([
            'legal_name' => 'RLS Test d.o.o. '.uniqid(),
            'public_name' => 'RLS Test',
            'country_code' => 'BA',
        ]);

        $this->createdOrganizationIds[] = $organization->id;

        return $organization;
    }

    private function createRestrictedRole(): void
    {
        $role = self::ROLE;
        $password = self::ROLE_PASSWORD;

        DB::unprepared(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE {$role} LOGIN PASSWORD '{$password}';
                END IF;
            END
            \$\$;
            ALTER ROLE {$role} NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
            GRANT USAGE ON SCHEMA public TO {$role};
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$role};
            GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$role};
        SQL);
    }

    private function registerRestrictedConnection(): void
    {
        /** @var array<string, mixed> $base */
        $base = config('database.connections.pgsql');

        config([
            'database.connections.'.self::CONNECTION => [
                ...$base,
                'username' => self::ROLE,
                'password' => self::ROLE_PASSWORD,
            ],
        ]);

        DB::purge(self::CONNECTION);
    }
}

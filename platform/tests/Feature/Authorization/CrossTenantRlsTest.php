<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Console\Commands\DeployCheck;
use App\Models\Organization;
use App\Models\Review;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\TestCase;

/**
 * Namjerne cross-tenant rute (migracija 000070) pod ne-privilegovanom ulogom + pokrivenost RLS-a.
 */
final class CrossTenantRlsTest extends TestCase
{
    use DatabaseTransactions;

    private const ROLE = 'termini_rls_test';

    protected function setUp(): void
    {
        parent::setUp();

        $role = self::ROLE;

        DB::unprepared(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE {$role} LOGIN PASSWORD 'rls-test-only';
                END IF;
            END
            \$\$;
            ALTER ROLE {$role} NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
            GRANT USAGE ON SCHEMA public TO {$role};
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$role};
        SQL);
    }

    public function test_every_table_with_organization_id_is_rls_covered_or_explicitly_exempt(): void
    {
        /** @var list<object{table_name: string}> $rows */
        $rows = DB::select("
            SELECT DISTINCT col.table_name
            FROM information_schema.columns col
            JOIN information_schema.tables t ON t.table_schema = col.table_schema AND t.table_name = col.table_name
            WHERE col.table_schema = current_schema() AND col.column_name = 'organization_id' AND t.table_type = 'BASE TABLE'
        ");
        $tenantTables = array_map(static fn (object $r): string => $r->table_name, $rows);

        $uncovered = array_diff($tenantTables, DeployCheck::RLS_TABLES, DeployCheck::SCOPE_ONLY_TABLES);
        $this->assertSame([], array_values($uncovered), 'Nova tenant tabela bez RLS-a: dodaj RLS politiku ili je (uz razlog) stavi u SCOPE_ONLY_TABLES.');

        $this->assertSame([], array_values(array_intersect(DeployCheck::RLS_TABLES, DeployCheck::SCOPE_ONLY_TABLES)));

        // RLS_TABLES doista imaju ENABLE + FORCE + politiku.
        /** @var list<object{relname: string}> $enforced */
        $enforced = DB::select('
            SELECT c.relname FROM pg_class c
            WHERE c.relnamespace = current_schema()::regnamespace AND c.relrowsecurity AND c.relforcerowsecurity
              AND EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid)
        ');
        $enforcedNames = array_map(static fn (object $r): string => $r->relname, $enforced);
        $this->assertSame([], array_values(array_diff(DeployCheck::RLS_TABLES, $enforcedNames)));

        // Obrnuto: tabela sa RLS-om koja nije u listi bi izmakla deploy:check.
        $this->assertSame([], array_values(array_diff(array_intersect($enforcedNames, $tenantTables), DeployCheck::RLS_TABLES)));
    }

    public function test_platform_admin_can_read_and_moderate_all_reviews_under_restricted_role(): void
    {
        [, , $reviewA, $reviewB] = $this->seedTwo(Review::class);

        $this->asRestricted(null);
        $this->assertSame([], $this->ids('SELECT id FROM reviews'), 'Bez konteksta nema recenzija.');

        $seen = CrossTenantAccess::asPlatformAdmin(fn (): array => $this->ids('SELECT id FROM reviews'));
        $this->assertContains($reviewA, $seen);
        $this->assertContains($reviewB, $seen);

        $affected = CrossTenantAccess::asPlatformAdmin(fn (): int => DB::update("UPDATE reviews SET status = 'removed' WHERE id = ?", [$reviewB]));
        $this->assertSame(1, $affected);

        // Test radi u omotnoj transakciji (DatabaseTransactions), pa se kontekst gasi ručno;
        // u produkciji ga gasi kraj transakcije (set_config is_local).
        DB::statement('SELECT set_config(?, ?, true)', ['termini.platform_admin', '']);
        $this->assertNotContains($reviewA, $this->ids('SELECT id FROM reviews'));
    }

    public function test_patient_reads_only_own_reviews_and_waitlist_across_tenants(): void
    {
        [, , $waitA, $waitB] = $this->seedTwo(WaitlistEntry::class);
        [, , $revA, $revB] = $this->seedTwo(Review::class);

        $patientOfA = $this->scalar(DB::table('waitlist_entries')->where('id', $waitA)->value('patient_identity_id'));
        $reviewPatientA = $this->scalar(DB::table('reviews')->where('id', $revA)->value('patient_identity_id'));

        $this->asRestricted(null);

        $waits = CrossTenantAccess::forPatient($patientOfA, fn (): array => $this->ids('SELECT id FROM waitlist_entries'));
        $this->assertContains($waitA, $waits);
        $this->assertNotContains($waitB, $waits, 'Klijent vidi tudju listu cekanja.');

        $reviews = CrossTenantAccess::forPatient($reviewPatientA, fn (): array => $this->ids('SELECT id FROM reviews'));
        $this->assertContains($revA, $reviews);
        $this->assertNotContains($revB, $reviews, 'Klijent vidi tudju recenziju.');

        $writes = CrossTenantAccess::forPatient($patientOfA, fn (): int => DB::update('UPDATE waitlist_entries SET priority = 5 WHERE id = ?', [$waitA]));
        $this->assertSame(0, $writes, 'Klijentska politika je samo za citanje.');
    }

    /**
     * @param  class-string<WaitlistEntry|Review>  $model
     * @return array{0: Organization, 1: Organization, 2: string, 3: string}
     */
    private function seedTwo(string $model): array
    {
        $factory = new TenantOwnedRowFactory;
        $a = Organization::create(['legal_name' => 'X-T '.uniqid(), 'public_name' => 'X', 'country_code' => 'BA']);
        $b = Organization::create(['legal_name' => 'X-T '.uniqid(), 'public_name' => 'X', 'country_code' => 'BA']);
        $idA = $factory->create($model, $a->id)->getKey();
        $idB = $factory->create($model, $b->id)->getKey();
        assert(is_string($idA) && is_string($idB));

        return [$a, $b, $idA, $idB];
    }

    private function asRestricted(?string $organizationId): void
    {
        DB::statement('RESET ROLE');
        DB::statement('SELECT set_config(?, ?, true)', ['termini.organization_id', $organizationId ?? '']);
        DB::statement('SET LOCAL ROLE '.self::ROLE);
    }

    private function scalar(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private function ids(string $sql): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = DB::select($sql);

        return array_map(static fn (object $r): string => $r->id, $rows);
    }
}

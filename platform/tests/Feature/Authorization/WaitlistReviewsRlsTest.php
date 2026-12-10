<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Organization;
use App\Models\Review;
use App\Models\WaitlistEntry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\TestCase;

/**
 * RLS za `waitlist_entries` i `reviews` (migracija 0001_01_01_000053), kroz sirovi SQL bez Eloquent scope-a.
 *
 * Za razliku od TenantIsolationRlsTest (zasebna konekcija, commit podataka), ovdje se unutar iste
 * transakcije prelazi na ne-privilegovanu rolu sa `SET LOCAL ROLE`: glavna konekcija je superuser i
 * zaobilazi RLS, a `SET LOCAL ROLE` je vraca na NOSUPERUSER/NOBYPASSRLS ponasanje bez commita podataka.
 */
final class WaitlistReviewsRlsTest extends TestCase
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

    public function test_waitlist_entries_are_isolated_per_tenant(): void
    {
        [$a, $b, $entryA, $entryB] = $this->seedTwo(WaitlistEntry::class);

        $this->asTenant($a->id);
        $ids = $this->ids('SELECT id FROM waitlist_entries');
        $this->assertContains($entryA, $ids);
        $this->assertNotContains($entryB, $ids, 'Lista cekanja tenanta B je vidljiva tenantu A.');

        $this->asTenant($b->id);
        $this->assertNotContains($entryA, $this->ids('SELECT id FROM waitlist_entries'));
    }

    public function test_waitlist_entries_are_empty_without_tenant_context(): void
    {
        $this->seedTwo(WaitlistEntry::class);

        $this->asTenant(null);
        $this->assertSame([], $this->ids('SELECT id FROM waitlist_entries'));
    }

    public function test_waitlist_entries_reject_update_of_other_tenant_row(): void
    {
        [$a, , , $entryB] = $this->seedTwo(WaitlistEntry::class);

        $this->asTenant($a->id);
        $affected = DB::update('UPDATE waitlist_entries SET priority = 9 WHERE id = ?', [$entryB]);

        $this->assertSame(0, $affected, 'Tenant A ne smije mijenjati red tenanta B.');
    }

    public function test_pending_reviews_are_isolated_and_insert_into_other_tenant_is_rejected(): void
    {
        [$a, $b, $reviewA, $reviewB] = $this->seedTwo(Review::class);

        $this->asTenant($a->id);
        $ids = $this->ids('SELECT id FROM reviews');
        $this->assertContains($reviewA, $ids);
        $this->assertNotContains($reviewB, $ids, 'Neobjavljena recenzija tenanta B je vidljiva tenantu A.');

        $this->asTenant(null);
        $this->assertSame([], $this->ids('SELECT id FROM reviews'), 'Bez konteksta nijedna neobjavljena recenzija nije vidljiva.');

        $this->asTenant($a->id);
        $this->expectException(QueryException::class);
        DB::insert(
            'INSERT INTO reviews (organization_id, patient_identity_id, appointment_id, rating)
             SELECT ?, patient_identity_id, appointment_id, 4 FROM reviews LIMIT 1',
            [$b->id]
        );
    }

    public function test_published_reviews_stay_publicly_readable_without_tenant_context(): void
    {
        [, , $reviewA, $reviewB] = $this->seedTwo(Review::class);
        DB::update("UPDATE reviews SET status = 'published', published_at = now() WHERE id = ?", [$reviewB]);

        $this->asTenant(null);
        $ids = $this->ids('SELECT id FROM reviews');

        $this->assertContains($reviewB, $ids, 'Objavljena recenzija mora ostati javno citljiva (prosjek ocjena u imeniku).');
        $this->assertNotContains($reviewA, $ids);
    }

    /**
     * @param  class-string<WaitlistEntry|Review>  $model
     * @return array{0: Organization, 1: Organization, 2: string, 3: string}
     */
    private function seedTwo(string $model): array
    {
        $factory = new TenantOwnedRowFactory;
        $a = $this->makeOrganization();
        $b = $this->makeOrganization();

        $idA = $factory->create($model, $a->id)->getKey();
        $idB = $factory->create($model, $b->id)->getKey();
        assert(is_string($idA) && is_string($idB));

        return [$a, $b, $idA, $idB];
    }

    private function asTenant(?string $organizationId): void
    {
        DB::statement('RESET ROLE');
        DB::statement('SELECT set_config(?, ?, true)', ['termini.organization_id', $organizationId ?? '']);
        DB::statement('SET LOCAL ROLE '.self::ROLE);
    }

    /**
     * @return list<string>
     */
    private function ids(string $sql): array
    {
        $ids = [];

        /** @var list<object{id: string}> $rows */
        $rows = DB::select($sql);

        foreach ($rows as $row) {
            $ids[] = $row->id;
        }

        return $ids;
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'RLS Test d.o.o. '.uniqid(),
            'public_name' => 'RLS Test',
            'country_code' => 'BA',
        ]);
    }
}

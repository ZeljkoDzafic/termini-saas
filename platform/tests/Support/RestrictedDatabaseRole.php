<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Pomoć za testove koji moraju dokazati ponašanje pod PRODUKCIJSKOM DB ulogom (bez SUPERUSER/BYPASSRLS).
 * Lokalna i CI rola je superuser pa RLS tamo ne djeluje; ovdje se unutar transakcije testa pravi ograničena
 * rola i na nju se prebacuje (`SET LOCAL ROLE`). Uzorak iz dental-saas `docs/TESTING.md` (RLS pod produkcijskom
 * rolom). Koristi se uz `DatabaseTransactions`: seed ide kao vlasnik (`asOwner()`), tok pod test se pokreće
 * pod `asRestricted()`.
 *
 * `asRestricted()` briše RLS varijable koje je prethodni korak ostavio u transakciji testa (u produkciji se gase
 * krajem transakcije zahtjeva), pa svaki korak počinje kao novi zahtjev.
 */
trait RestrictedDatabaseRole
{
    private const string RESTRICTED_ROLE = 'termini_rls_test';

    protected function prepareRestrictedRole(): void
    {
        $role = self::RESTRICTED_ROLE;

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
            GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$role};
        SQL);
    }

    protected function asOwner(): void
    {
        DB::statement('RESET ROLE');
    }

    protected function asRestricted(): void
    {
        DB::statement('RESET ROLE');
        $this->clearRlsVariables();
        DB::statement('SET LOCAL ROLE '.self::RESTRICTED_ROLE);
    }

    protected function clearRlsVariables(): void
    {
        foreach (['termini.organization_id', 'termini.patient_identity_id', 'termini.platform_admin', 'termini.user_id'] as $variable) {
            DB::statement('SELECT set_config(?, ?, true)', [$variable, '']);
        }
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RLS za `subscriptions` i `sponsored_campaigns` (docs/product/RLS-COVERAGE.md). Obje dobijaju ENABLE + FORCE + `tenant_isolation` (citanje i pisanje samo u kontekstu
// biznisa) i `platform_admin_access` (platform panel i sistemski tokovi naplate: istek probnog perioda, webhook naplate; `termini.platform_admin = 'on'`).
// Jedina javna politika: `sponsored_campaigns.public_active_read` (SELECT) otkriva samo aktivnu kampanju ciji period obuhvata trenutak, tacno ono sto javni imenik
// vec prikazuje uz oznaku reklame (`SponsoredPlacementService`). Pretplate nemaju javnu politiku: plan biznisa se cita u kontekstu tog biznisa (`EntitlementService`).
return new class extends Migration
{
    private const array TABLES = ['subscriptions', 'sponsored_campaigns'];

    private const string ORG = "NULLIF(current_setting('termini.organization_id', true), '')::uuid";

    /**
     * @return list<string>
     */
    public static function statements(): array
    {
        $sql = [];

        foreach (self::TABLES as $table) {
            $sql[] = "ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY";
            $sql[] = "ALTER TABLE {$table} FORCE ROW LEVEL SECURITY";
            $sql[] = "CREATE POLICY tenant_isolation ON {$table} USING (organization_id = ".self::ORG.') WITH CHECK (organization_id = '.self::ORG.')';
            $sql[] = "CREATE POLICY platform_admin_access ON {$table} USING (current_setting('termini.platform_admin', true) = 'on') WITH CHECK (current_setting('termini.platform_admin', true) = 'on')";
        }

        $sql[] = 'CREATE POLICY public_active_read ON sponsored_campaigns FOR SELECT USING (active = true AND period @> now())';

        return $sql;
    }

    public function up(): void
    {
        foreach (self::statements() as $statement) {
            DB::statement($statement);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['tenant_isolation', 'platform_admin_access', 'public_active_read'] as $policy) {
                DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};

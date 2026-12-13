<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RLS za preostalih sest tabela (docs/product/RLS-COVERAGE.md): provider_engagements, practice_relationships, invoices, payments, organization_memberships i
// notification_log. Svaka dobija ENABLE + FORCE + `tenant_isolation` (citanje i pisanje samo u kontekstu biznisa) i `platform_admin_access` (platform panel i sistemski
// tokovi: izvjestaj o dostavi, istek licenci, lookup reference uplate; `termini.platform_admin = 'on'`). Uske SELECT politike za tokove bez konteksta biznisa:
//   - provider_engagements.public_listed_read: angazman na javno objavljenoj lokaciji (imenik, javni profil i widget pokazuju ko radi na lokaciji; ostalo je u kontekstu biznisa);
//   - practice_relationships.patient_own_read: klijentski portal (`termini.patient_identity_id`) vidi samo vlastite odnose;
//   - invoices.patient_own_read / payments.patient_own_read: klijent vidi samo vlastite racune i uplate po njima (samo SELECT);
//   - organization_memberships.user_own_read: prijava, izbor biznisa i provjera clanstva citaju clanstva PRIJE konteksta biznisa; korisnik vidi VLASTITA clanstva
//     (`termini.user_id`, postavlja `CrossTenantAccess::forUser`). Nema upisa bez konteksta biznisa.
// notification_log nema javnu politiku: pisci i dedup upiti rade u kontekstu biznisa, izvjestaj o dostavi (vanjski webhook) i pregled u platform panelu kao platforma.
return new class extends Migration
{
    private const array TABLES = [
        'provider_engagements',
        'practice_relationships',
        'invoices',
        'payments',
        'organization_memberships',
        'notification_log',
    ];

    private const string ORG = "NULLIF(current_setting('termini.organization_id', true), '')::uuid";

    private const string PATIENT = "NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid";

    private const string USER = "NULLIF(current_setting('termini.user_id', true), '')::uuid";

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

        $sql[] = 'CREATE POLICY public_listed_read ON provider_engagements FOR SELECT USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true))';
        $sql[] = 'CREATE POLICY patient_own_read ON practice_relationships FOR SELECT USING (patient_identity_id = '.self::PATIENT.')';
        $sql[] = 'CREATE POLICY patient_own_read ON invoices FOR SELECT USING (patient_identity_id = '.self::PATIENT.')';
        $sql[] = 'CREATE POLICY patient_own_read ON payments FOR SELECT USING (invoice_id IN (SELECT i.id FROM invoices i WHERE i.patient_identity_id = '.self::PATIENT.'))';
        $sql[] = 'CREATE POLICY user_own_read ON organization_memberships FOR SELECT USING (user_id = '.self::USER.')';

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
        foreach (array_reverse(self::TABLES) as $table) {
            foreach (['tenant_isolation', 'platform_admin_access', 'public_listed_read', 'patient_own_read', 'user_own_read'] as $policy) {
                DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};

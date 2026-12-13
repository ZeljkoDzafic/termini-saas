<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RLS za tabele koje su do sada imale samo Eloquent scope + policy (docs/product/RLS-COVERAGE.md). Svaka tabela dobija ENABLE + FORCE + `tenant_isolation`
// (citanje i pisanje samo u kontekstu biznisa) i `platform_admin_access` (platform panel, `termini.platform_admin = 'on'`). Javni tokovi bez tenant konteksta
// (imenik, javni profil, widget, javna rezervacija, sitemap) dobijaju UZE, SELECT-only politike koje otkrivaju samo ono sto je vec javno po aplikacionom
// pravilu:
//   - locations: public_listed; services: public; public_profiles: published; location_closures: published;
//   - location_opening_hours / location_languages / price_items: samo za javnu lokaciju odnosno javnu uslugu;
//   - provider_absences: samo redovi sa `cross_practice_shared` (CrossPracticeBusyMask namjerno cita zauzetost osoblja izmedju biznisa) ili bez organizacije;
//   - klijentski portal (`termini.patient_identity_id`): lokacija i usluga SVOG termina (preko `appointments`, koji vec ima patient_own_read).
// Tabele ciji su citaoci siri (provider_engagements, practice_relationships, organization_memberships, invoices, payments, notification_log, subscriptions,
// sponsored_campaigns) NISU u ovoj migraciji; uslovi su opisani u docs/product/RLS-COVERAGE.md.
return new class extends Migration
{
    private const array TABLES = [
        'locations',
        'location_opening_hours',
        'location_languages',
        'location_closures',
        'services',
        'price_items',
        'public_profiles',
        'resources',
        'resource_blocks',
        'engagement_schedules',
        'provider_absences',
    ];

    private const string ORG = "NULLIF(current_setting('termini.organization_id', true), '')::uuid";

    private const string PATIENT = "NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid";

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

        $sql[] = 'CREATE POLICY public_listed_read ON locations FOR SELECT USING (public_listed = true)';
        $sql[] = 'CREATE POLICY patient_own_read ON locations FOR SELECT USING (id IN (SELECT a.location_id FROM appointments a WHERE a.patient_identity_id = '.self::PATIENT.'))';
        $sql[] = 'CREATE POLICY public_listed_read ON location_opening_hours FOR SELECT USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true))';
        $sql[] = 'CREATE POLICY public_listed_read ON location_languages FOR SELECT USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true))';
        $sql[] = 'CREATE POLICY public_published_read ON location_closures FOR SELECT USING (published = true)';
        $sql[] = 'CREATE POLICY public_listed_read ON services FOR SELECT USING (public = true)';
        $sql[] = 'CREATE POLICY patient_own_read ON services FOR SELECT USING (id IN (SELECT a.service_id FROM appointments a WHERE a.patient_identity_id = '.self::PATIENT.'))';
        $sql[] = 'CREATE POLICY public_listed_read ON price_items FOR SELECT USING (service_id IS NOT NULL AND service_id IN (SELECT s.id FROM services s WHERE s.public = true))';
        $sql[] = 'CREATE POLICY public_published_read ON public_profiles FOR SELECT USING (published = true)';
        $sql[] = 'CREATE POLICY cross_practice_shared_read ON provider_absences FOR SELECT USING (cross_practice_shared = true OR organization_id IS NULL)';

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
            foreach (['tenant_isolation', 'platform_admin_access', 'public_listed_read', 'public_published_read', 'patient_own_read', 'cross_practice_shared_read'] as $policy) {
                DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};

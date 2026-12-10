<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 13 "Row Level Security" (nastavak migracije 0001_01_01_000013).
//
// `waitlist_entries` i `reviews` imaju `organization_id`, ali do sada nisu imale RLS politiku, pa je
// izolaciju tenanta drzao samo Eloquent global scope (koji se zaobilazi sirovim upitom).
//
// - waitlist_entries: standardna `tenant_isolation` politika (USING + WITH CHECK).
// - reviews: ista politika PLUS siroka SELECT politika samo za objavljene recenzije
//   (`status = 'published'`). Objavljene recenzije su javne po dizajnu (profil u imeniku,
//   TrustSignalsService racuna prosjek preko biznisa bez tenant konteksta); bez te politike bi
//   javni prosjek ocjena pao na 0. Pisanje i citanje neobjavljenih recenzija ostaje tenant-scoped.
//
// Poznata posljedica koju treba provjeriti na stagingu pod ne-privilegovanom ulogom: kod koji cita
// tudje (neobjavljene) recenzije ili cross-tenant liste cekanja bez tenant konteksta (platform panel
// moderacija recenzija, PatientPortal) vraca prazno dok ne postavi kontekst; vidi docs/CODEX_REVIEW_2026-12.md.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['waitlist_entries', 'reviews'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            ");
        }

        DB::statement("CREATE POLICY published_public_read ON reviews FOR SELECT USING (status = 'published')");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS published_public_read ON reviews');

        foreach (['reviews', 'waitlist_entries'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};

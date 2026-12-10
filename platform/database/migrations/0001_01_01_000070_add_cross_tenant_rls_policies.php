<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 13 (nastavak 000053).
//
// Namjerne cross-tenant rute za `reviews` i `waitlist_entries` pod ne-privilegovanom DB ulogom:
//
// - `termini.platform_admin = 'on'` (postavlja App\Support\Tenancy\CrossTenantAccess iz platform
//   panela, samo za korisnika sa is_platform_admin): moderacija recenzija (citanje + promjena statusa).
// - `termini.patient_identity_id = <uuid>` (postavlja CrossTenantAccess::forPatient u klijentskom
//   portalu): klijent cita SAMO svoje recenzije i svoje liste cekanja kod svih biznisa.
//
// Obje promjenljive su transakcijske (set_config is_local) i ne postoje bez eksplicitnog poziva,
// pa je zadano ponasanje i dalje fail-closed. Politike su PERMISSIVE i spajaju se sa tenant_isolation.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE POLICY platform_admin_access ON reviews
              USING (current_setting('termini.platform_admin', true) = 'on')
              WITH CHECK (current_setting('termini.platform_admin', true) = 'on')
        ");

        foreach (['reviews', 'waitlist_entries'] as $table) {
            DB::statement("
                CREATE POLICY patient_own_read ON {$table} FOR SELECT
                  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON waitlist_entries');
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON reviews');
        DB::statement('DROP POLICY IF EXISTS platform_admin_access ON reviews');
    }
};

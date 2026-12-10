<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 13 (nastavak 000070).
//
// Klijentski portal je namjerno cross-tenant: klijent je globalni identitet koji koristi vise biznisa. Pod
// ne-privilegovanom DB ulogom `appointments`, `client_packages` i sl. bez tenant varijable vracaju 0 redova,
// pa portal (termini, paketi, avansi, marketinski pristanak) mora imati uske politike.
// Varijabla `termini.patient_identity_id` (CrossTenantAccess::forPatient) je transakcijska i izvodi se
// iskljucivo iz prijavljenog klijenta (nikad iz parametra zahtjeva); bez nje politike ne propustaju nista.
//
// - appointments, client_packages, package_redemptions, appointment_deposits: SAMO SELECT nad vlastitim redovima
//   (finansijski podaci klijentu su read-only; upis ostaje u kontekstu biznisa).
// - marketing_consents: SELECT/INSERT/UPDATE nad vlastitim redovima. INSERT dozvoljava samo izvor `patient_portal`
//   ili `online_booking`, nikad vec opozvan red, i samo kod biznisa sa kojim klijent ima aktivan odnos
//   (practice_relationships). Nema DELETE: red je dokaz o pristanku.
// - marketing_consents.source dobija vrijednost `online_booking` (pristanak sa forme za zakazivanje).
return new class extends Migration
{
    private const string CTX = "NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid";

    public function up(): void
    {
        $ctx = self::CTX;

        DB::statement("CREATE POLICY patient_own_read ON appointments FOR SELECT USING (patient_identity_id = {$ctx})");
        DB::statement("CREATE POLICY patient_own_read ON client_packages FOR SELECT USING (patient_identity_id = {$ctx})");
        DB::statement("
            CREATE POLICY patient_own_read ON package_redemptions FOR SELECT
              USING (EXISTS (SELECT 1 FROM client_packages cp WHERE cp.id = package_redemptions.client_package_id AND cp.patient_identity_id = {$ctx}))
        ");
        DB::statement("
            CREATE POLICY patient_own_read ON appointment_deposits FOR SELECT
              USING (EXISTS (SELECT 1 FROM appointments a WHERE a.id = appointment_deposits.appointment_id AND a.patient_identity_id = {$ctx}))
        ");

        DB::statement('ALTER TABLE marketing_consents DROP CONSTRAINT IF EXISTS marketing_consents_source_check');
        DB::statement("ALTER TABLE marketing_consents ADD CONSTRAINT marketing_consents_source_check CHECK (source IN ('patient_portal', 'in_practice', 'legacy_import', 'online_booking'))");

        DB::statement("CREATE POLICY patient_own_read ON marketing_consents FOR SELECT USING (patient_identity_id = {$ctx})");
        DB::statement("
            CREATE POLICY patient_own_insert ON marketing_consents FOR INSERT
              WITH CHECK (
                patient_identity_id = {$ctx}
                AND source IN ('patient_portal', 'online_booking')
                AND revoked_at IS NULL AND revoked_by_user_id IS NULL
                AND EXISTS (
                  SELECT 1 FROM practice_relationships pr
                  WHERE pr.organization_id = marketing_consents.organization_id
                    AND pr.patient_identity_id = {$ctx}
                    AND pr.status = 'active'
                )
              )
        ");
        DB::statement("
            CREATE POLICY patient_own_update ON marketing_consents FOR UPDATE
              USING (patient_identity_id = {$ctx})
              WITH CHECK (patient_identity_id = {$ctx})
        ");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS patient_own_update ON marketing_consents');
        DB::statement('DROP POLICY IF EXISTS patient_own_insert ON marketing_consents');
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON marketing_consents');
        DB::statement('ALTER TABLE marketing_consents DROP CONSTRAINT IF EXISTS marketing_consents_source_check');
        DB::statement("ALTER TABLE marketing_consents ADD CONSTRAINT marketing_consents_source_check CHECK (source IN ('patient_portal', 'in_practice', 'legacy_import'))");
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON appointment_deposits');
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON package_redemptions');
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON client_packages');
        DB::statement('DROP POLICY IF EXISTS patient_own_read ON appointments');
    }
};

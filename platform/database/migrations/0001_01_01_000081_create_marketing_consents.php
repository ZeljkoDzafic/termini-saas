<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Port iz dental-saas (PX-13/PX-32): marketinski pristanak po biznisu i namjeni, zasebna tabela sa RLS.
// Opoziv postavlja revoked_at (red se ne brise: dokaz da je pristanak postojao i kada je povucen);
// notice_version je verzija teksta koji je klijent prihvatio. Postojeci `organization_patient_records.marketing_opt_in`
// ostaje kao izvedena zastavica (koristi je masovna obavijest), a stari pristanci se prepisuju SAMO za
// rodjendansku cestitku (do sada jedina automatska marketinska poruka); recall traži novi pristanak.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE marketing_consents (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              purpose text NOT NULL CHECK (purpose IN ('birthday_greeting', 'recall')),
              source text NOT NULL CHECK (source IN ('patient_portal', 'in_practice', 'legacy_import')),
              notice_version text NOT NULL,
              recorded_by_user_id uuid REFERENCES users(id),
              granted_at timestamptz NOT NULL DEFAULT now(),
              revoked_at timestamptz,
              revoked_by_user_id uuid REFERENCES users(id)
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX marketing_consents_active_idx ON marketing_consents (organization_id, patient_identity_id, purpose) WHERE revoked_at IS NULL');
        DB::statement('ALTER TABLE marketing_consents ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE marketing_consents FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON marketing_consents
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            SQL);

        // Prepis starih pristanaka po biznisu (RLS: organization_patient_records trazi tenant varijablu).
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            DB::transaction(function () use ($organizationId): void {
                DB::statement("SELECT set_config('termini.organization_id', ?, true)", [$organizationId]);
                DB::statement(<<<'SQL'
                    INSERT INTO marketing_consents (organization_id, patient_identity_id, purpose, source, notice_version, granted_at)
                    SELECT organization_id, patient_identity_id, 'birthday_greeting', 'legacy_import', 'legacy-v0', COALESCE(marketing_opt_in_at, now())
                    FROM organization_patient_records
                    WHERE marketing_opt_in = true AND organization_id = ?::uuid
                    SQL, [$organizationId]);
            });
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS marketing_consents');
    }
};

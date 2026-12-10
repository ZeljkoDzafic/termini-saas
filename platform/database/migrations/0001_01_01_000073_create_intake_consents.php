<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 004 X15: saglasnosti uz samoprijavu (generičke forme). Saglasnost je vezana za verziju teksta
// (`consent_version` + SHA-256 prikazanog teksta), jezik prikaza i moze se opozvati; opoziv se ne brise
// nego se biljezi (`revoked_at`). Zdravstvena polja su moguca samo u presetima physio/massage_spa/tattoo.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE intake_consents (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_intake_id uuid NOT NULL REFERENCES patient_intakes(id),
              patient_identity_id uuid REFERENCES patient_identities(id),
              scope text NOT NULL CHECK (scope ~ '^[a-z][a-z0-9_]{1,39}$'),
              consent_version text NOT NULL CHECK (char_length(consent_version) BETWEEN 1 AND 40),
              text_sha256 char(64) NOT NULL,
              locale varchar(8) NOT NULL,
              granted_at timestamptz NOT NULL DEFAULT now(),
              revoked_at timestamptz,
              revoked_reason text CHECK (revoked_reason IS NULL OR char_length(revoked_reason) <= 300),
              revoked_by_user_id uuid REFERENCES users(id),
              UNIQUE (patient_intake_id, scope)
            )
            SQL);
        DB::statement('CREATE INDEX intake_consents_org_idx ON intake_consents (organization_id, scope, granted_at)');
        DB::statement('ALTER TABLE intake_consents ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE intake_consents FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON intake_consents
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS intake_consents');
    }
};

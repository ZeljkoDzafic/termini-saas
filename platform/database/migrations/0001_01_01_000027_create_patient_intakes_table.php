<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 05 (patient_intakes) + RLS sekcija.
//
// Spec 002 PX-16: novi pacijent skenira QR na recepciji i sam popuni podatke i zdravstveni
// upitnik. Zapis je ZAHTJEV koji osoblje pregleda i prihvati (novi ili postojeci karton,
// provjera duplikata) ili odbije. Licni i zdravstveni podaci su sifrovani kao u
// patient_identities; tabela je tenant-owned sa FORCE RLS.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE patient_intakes (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              legal_name_enc bytea NOT NULL,
              date_of_birth_enc bytea,
              contact_enc bytea,
              questionnaire_enc bytea,
              status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'accepted', 'rejected')),
              patient_identity_id uuid REFERENCES patient_identities(id),
              reviewed_by_user_id uuid REFERENCES users(id),
              reviewed_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX patient_intakes_org_status_idx ON patient_intakes (organization_id, status, created_at)');
        DB::statement('ALTER TABLE patient_intakes ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE patient_intakes FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON patient_intakes
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE patient_intakes');
    }
};

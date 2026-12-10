<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 004 X14: provizije osoblja. Pravilo je po usluzi i/ili osoblju: posto od uplata ili fiksni iznos
// po zavrsenom terminu. Najspecificnije pravilo pobjedjuje: (osoblje + usluga) > (osoblje) > (usluga) > (zadano).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE commission_rules (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              provider_id uuid REFERENCES providers(id),
              service_id uuid REFERENCES services(id),
              type text NOT NULL CHECK (type IN ('percent', 'fixed')),
              value numeric(10,2) NOT NULL CHECK (value >= 0),
              active boolean NOT NULL DEFAULT true,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (type <> 'percent' OR value <= 100)
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX commission_rules_scope_idx ON commission_rules (organization_id, COALESCE(provider_id, \'00000000-0000-0000-0000-000000000000\'::uuid), COALESCE(service_id, \'00000000-0000-0000-0000-000000000000\'::uuid)) WHERE active');
        DB::statement('ALTER TABLE commission_rules ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE commission_rules FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON commission_rules
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS commission_rules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// ADR T-0001 korak 1 (spec 003 D02): varijante usluge sa vlastitim trajanjem i (opcionom) cijenom, npr. "Sisanje
// kratko 30 min / dugo 60 min". Varijanta ne mijenja pravila dostupnosti: bira se "efektivna usluga" sa trajanjem
// varijante (App\Domain\Scheduling\EffectiveService) pa engine, hold, potvrda i pomjeranje rade nepromijenjeno.
// Termin pamti izabranu varijantu (appointments.service_variant_id). Tabela je pod RLS-om biznisa; javni tok je cita
// unutar konteksta biznisa.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE service_variants (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              service_id uuid NOT NULL REFERENCES services(id) ON DELETE CASCADE,
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 120),
              duration_min integer NOT NULL CHECK (duration_min > 0 AND duration_min <= 1440),
              price_amount numeric(10,2) CHECK (price_amount IS NULL OR price_amount >= 0),
              position smallint NOT NULL DEFAULT 0,
              active boolean NOT NULL DEFAULT true,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX service_variants_service_idx ON service_variants (service_id, position)');
        DB::statement('ALTER TABLE service_variants ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE service_variants FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON service_variants
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
        DB::statement('ALTER TABLE appointments ADD COLUMN service_variant_id uuid REFERENCES service_variants(id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointments DROP COLUMN IF EXISTS service_variant_id');
        DB::statement('DROP TABLE IF EXISTS service_variants');
    }
};

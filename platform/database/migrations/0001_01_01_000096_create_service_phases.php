<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// ADR T-0001 korak 3 (spec 003 D01, capability `passive_phases`): usluga se sastoji od uzastopnih faza, aktivnih (osoblje
// radi) i pasivnih (osoblje je slobodno, a mjesto/resurs ostaje zauzet), npr. farbanje: nanosenje - djelovanje boje -
// ispiranje. Osoblje je zauzeto samo u aktivnim fazama (po jedan provider_busy_interval po aktivnoj fazi; constraint
// ostaje ispravan jer se intervali istog termina ne preklapaju), a resursi cijelo trajanje. Prva i zadnja faza moraju
// biti aktivne (CHECK nad skupom je u aplikaciji, PhasePlan). Tabela je pod RLS-om biznisa.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE service_phases (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              service_id uuid NOT NULL REFERENCES services(id) ON DELETE CASCADE,
              position smallint NOT NULL CHECK (position >= 0),
              kind text NOT NULL CHECK (kind IN ('active', 'passive')),
              duration_min integer NOT NULL CHECK (duration_min > 0 AND duration_min <= 1440),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (service_id, position)
            )
            SQL);
        DB::statement('ALTER TABLE service_phases ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE service_phases FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON service_phases
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS service_phases');
    }
};

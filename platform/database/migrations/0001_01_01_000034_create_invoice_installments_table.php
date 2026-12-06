<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 09 (invoice_installments) + RLS sekcija.
//
// Plan otplate na rate: dogovoreni iznosi i rokovi za jednu fakturu. Rata nema svoj status u bazi:
// placena je kad zbir zavrsenih uplata pokrije zbir rata do nje (InstallmentPlanService::schedule),
// pa uplata nikad ne mora "pogoditi" ratu i nema dvostrukog knjizenja.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE invoice_installments (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              invoice_id uuid NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
              sequence smallint NOT NULL CHECK (sequence >= 1),
              due_on date NOT NULL,
              amount numeric(12,2) NOT NULL CHECK (amount > 0),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (invoice_id, sequence)
            )
            SQL);
        DB::statement('CREATE INDEX invoice_installments_org_due_idx ON invoice_installments (organization_id, due_on)');
        DB::statement('ALTER TABLE invoice_installments ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE invoice_installments FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON invoice_installments
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE invoice_installments');
    }
};

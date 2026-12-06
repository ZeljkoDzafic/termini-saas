<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (lab_orders) + RLS sekcija.
//
// Spec 002 PX-18: radni nalog zubotehnickoj laboratoriji. Laboratorija nema nalog: radi preko
// potpisanog linka i vidi samo minimum (sifra naloga, inicijali, zubi, boja, upute, rok) bez
// imena pacijenta i bez dijagnoze. Cijena laboratorije i rok su za mjesecni obracun.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE lab_orders (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              provider_id uuid REFERENCES providers(id),
              lab_name text NOT NULL,
              lab_contact text,
              work_type text NOT NULL CHECK (work_type IN ('crown', 'bridge', 'veneer', 'inlay', 'implant_crown', 'denture', 'partial_denture', 'night_guard', 'aligner', 'other')),
              teeth text,
              shade text,
              instructions text,
              due_date date,
              status text NOT NULL DEFAULT 'sent' CHECK (status IN ('sent', 'accepted', 'in_progress', 'ready', 'delivered', 'cancelled')),
              lab_price numeric(12,2) CHECK (lab_price IS NULL OR lab_price >= 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              lab_note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              updated_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX lab_orders_org_status_idx ON lab_orders (organization_id, status, due_date)');
        DB::statement('ALTER TABLE lab_orders ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE lab_orders FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON lab_orders
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE lab_orders');
    }
};

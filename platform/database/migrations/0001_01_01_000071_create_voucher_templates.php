<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Predlosci poklon bonova (spec 005 O05): preset kreira nekoliko iznosa koje biznis jednim klikom
// izdaje; sam bon (kod, saldo) nastaje tek pri izdavanju kroz VoucherService.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE voucher_templates (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 120),
              amount numeric(10,2) NOT NULL CHECK (amount > 0),
              currency char(3) NOT NULL DEFAULT 'BAM',
              validity_days integer CHECK (validity_days IS NULL OR validity_days BETWEEN 1 AND 3650),
              active boolean NOT NULL DEFAULT true,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX voucher_templates_preset_key_idx ON voucher_templates (organization_id, preset_key) WHERE preset_key IS NOT NULL');
        DB::statement('ALTER TABLE voucher_templates ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE voucher_templates FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON voucher_templates
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS voucher_templates');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 006 O02 (ADR T-0007 D8 dopuna): spajanje gostiju po telefonu ili e-mailu UZ PRISTANAK i iza flaga `table_settings.guest_matching_enabled`
// (zadano iskljuceno). Kontakt je sifrovan i nepodesan za pretragu, pa se cuva samo slijepi indeks po biznisu (HMAC normalizovanog kontakta, bez
// ikakvog citljivog podatka) koji pokazuje na identitet gosta. Zapis nastaje samo kad je gost pristao (ili osoblje unosi gosta u vlastitu evidenciju);
// brisanje identiteta/anonimizacija brise i kljuceve.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE table_settings ADD COLUMN guest_matching_enabled boolean NOT NULL DEFAULT false');

        DB::statement(<<<'SQL'
            CREATE TABLE table_guest_keys (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id) ON DELETE CASCADE,
              kind text NOT NULL CHECK (kind IN ('phone', 'email')),
              key_hash text NOT NULL CHECK (char_length(key_hash) = 64),
              consent_source text NOT NULL CHECK (consent_source IN ('guest_checkbox', 'staff_entry')),
              consented_at timestamptz NOT NULL DEFAULT now(),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, kind, key_hash)
            )
            SQL);
        DB::statement('CREATE INDEX table_guest_keys_identity_idx ON table_guest_keys (patient_identity_id)');
        DB::statement('ALTER TABLE table_guest_keys ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE table_guest_keys FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON table_guest_keys
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS table_guest_keys');
        DB::statement('ALTER TABLE table_settings DROP COLUMN IF EXISTS guest_matching_enabled');
    }
};

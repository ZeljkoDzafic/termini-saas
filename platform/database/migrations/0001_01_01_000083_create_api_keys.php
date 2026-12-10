<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Port iz dental-saas PX-43: API kljucevi po biznisu. U bazi je samo SHA-256 tajne (prikazuje se jednom pri izdavanju),
// prefiks od 8 znakova za prepoznavanje, dozvole (scopes), rok, opoziv, rotacija i limit zahtjeva po kljucu. RLS po biznisu.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE api_keys (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              name text NOT NULL,
              prefix text NOT NULL,
              key_hash text NOT NULL,
              scopes jsonb NOT NULL DEFAULT '[]',
              rate_limit_per_minute integer NOT NULL DEFAULT 60 CHECK (rate_limit_per_minute BETWEEN 1 AND 600),
              expires_at timestamptz NOT NULL,
              last_used_at timestamptz,
              revoked_at timestamptz,
              created_by_user_id uuid REFERENCES users(id),
              rotated_from_id uuid REFERENCES api_keys(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX api_keys_org_idx ON api_keys (organization_id, revoked_at)');
        DB::statement('ALTER TABLE api_keys ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE api_keys FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON api_keys
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS api_keys');
    }
};

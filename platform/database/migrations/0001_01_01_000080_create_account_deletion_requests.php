<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Port iz dental-saas (PX-31) prosiren: zahtjev za brisanje naloga sa grace periodom. Tabela je GLOBALNA
// (users nisu tenant podatak), nema organization_id pa nema RLS; pristupaju joj samo servisi.
// `email_hash` je sha256 normalizovane adrese (dokaz i dedup bez cuvanja adrese nakon anonimizacije).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE account_deletion_requests (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              user_id uuid NOT NULL REFERENCES users(id),
              kind text NOT NULL CHECK (kind IN ('client', 'staff', 'owner')),
              source text NOT NULL CHECK (source IN ('public_page', 'portal', 'panel')),
              status text NOT NULL DEFAULT 'awaiting_confirmation'
                CHECK (status IN ('awaiting_confirmation', 'scheduled', 'cancelled', 'completed', 'blocked')),
              email_hash char(64),
              blocked_reason text,
              requested_at timestamptz NOT NULL DEFAULT now(),
              confirmed_at timestamptz,
              scheduled_for timestamptz,
              cancelled_at timestamptz,
              completed_at timestamptz
            )
            SQL);
        DB::statement("CREATE UNIQUE INDEX account_deletion_requests_open_idx ON account_deletion_requests (user_id) WHERE status IN ('awaiting_confirmation', 'scheduled')");
        DB::statement("CREATE INDEX account_deletion_requests_due_idx ON account_deletion_requests (scheduled_for) WHERE status = 'scheduled'");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS account_deletion_requests');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 004 X21: uredjaji osoblja za push (iza flaga mobile.push_enabled). Vezano za korisnika, ne za
// organizaciju (nema organization_id, pa nije tenant tabela); token je sifrovan aplikacionim kljucem.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE staff_devices (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              user_id uuid NOT NULL REFERENCES users(id),
              platform text NOT NULL CHECK (platform IN ('android', 'ios')),
              token_hash char(64) NOT NULL,
              token_enc text NOT NULL,
              created_at timestamptz NOT NULL DEFAULT now(),
              last_seen_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (user_id, token_hash)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS staff_devices');
    }
};

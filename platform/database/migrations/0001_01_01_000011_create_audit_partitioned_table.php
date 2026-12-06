<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 11 "Audit (particionisano)". Generated identity kolona, kompozitni
// PRIMARY KEY (id, occurred_at), PARTITION BY RANGE, DEFAULT particija i mjesecne particije
// nisu podrzane od Schema Builder-a, pa je citava sekcija DB::statement().
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE TABLE access_audit_logs (
              id bigint GENERATED ALWAYS AS IDENTITY,
              occurred_at timestamptz NOT NULL DEFAULT now(),
              actor_user_id uuid REFERENCES users(id),
              acting_organization_id uuid REFERENCES organizations(id),
              patient_identity_id uuid REFERENCES patient_identities(id),
              action text NOT NULL,
              resource_type text NOT NULL,
              resource_id uuid,
              purpose text,
              consent_grant_id uuid REFERENCES consent_grants(id),
              result text NOT NULL,
              context jsonb NOT NULL DEFAULT '{}',
              PRIMARY KEY (id, occurred_at)
            ) PARTITION BY RANGE (occurred_at)
        ");

        // Sigurnosna mreza: hvata sve sto ne upadne u eksplicitnu mjesecnu particiju (vidi
        // napomenu u db/schema.sql). Audit log je append-only i obavezan po Ustavu §4.
        DB::statement('CREATE TABLE access_audit_logs_default PARTITION OF access_audit_logs DEFAULT');

        // Primjer mjesecnih particija za tekucu (2026) godinu. U produkciji ih kreira
        // scheduled job (pg_cron/pg_partman) po istom obrascu imenovanja unaprijed.
        DB::statement("
            CREATE TABLE access_audit_logs_2026_07 PARTITION OF access_audit_logs
              FOR VALUES FROM ('2026-07-01') TO ('2026-08-01')
        ");
        DB::statement("
            CREATE TABLE access_audit_logs_2026_08 PARTITION OF access_audit_logs
              FOR VALUES FROM ('2026-08-01') TO ('2026-09-01')
        ");
        DB::statement("
            CREATE TABLE access_audit_logs_2026_09 PARTITION OF access_audit_logs
              FOR VALUES FROM ('2026-09-01') TO ('2026-10-01')
        ");
        DB::statement("
            CREATE TABLE access_audit_logs_2026_10 PARTITION OF access_audit_logs
              FOR VALUES FROM ('2026-10-01') TO ('2026-11-01')
        ");

        // Append-only po Ustavu §4: niko ne smije mijenjati ili brisati vec upisan audit red.
        // Napomena: privilegije se ne prenose automatski na particije kreirane kasnije od
        // strane scheduled joba - taj job mora ponoviti isti REVOKE nad svakom novom particijom.
        DB::statement('REVOKE UPDATE, DELETE ON access_audit_logs FROM PUBLIC');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS access_audit_logs_2026_10');
        DB::statement('DROP TABLE IF EXISTS access_audit_logs_2026_09');
        DB::statement('DROP TABLE IF EXISTS access_audit_logs_2026_08');
        DB::statement('DROP TABLE IF EXISTS access_audit_logs_2026_07');
        DB::statement('DROP TABLE IF EXISTS access_audit_logs_default');
        // DROP TABLE parenta u PostgreSQL automatski uklanja preostale particije.
        DB::statement('DROP TABLE IF EXISTS access_audit_logs');
    }
};

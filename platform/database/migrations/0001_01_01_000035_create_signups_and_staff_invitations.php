<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (pending_signups, staff_invitations) + RLS sekcija.
//
// Samostalna registracija (ordinacija, pacijent) i pozivnice za osoblje.
//
// pending_signups: zahtjev za registraciju PRIJE potvrde emaila. Nalog, ordinacija i lokacija
// nastaju tek kad se otvori link iz emaila, pa niko ne moze zauzeti tudji email. Lozinka je vec
// hesirana, a cijeli payload sifrovan (ime, telefon, naziv ordinacije). Nije tenant tabela: prije
// potvrde ordinacija ne postoji.
//
// staff_invitations: vlasnik poziva stomatologa ili osoblje emailom i ulogom. U bazi je samo hash
// tokena; link je /pozivnica/{organizacija}/{token}, pa javna ruta moze postaviti RLS kontekst.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE pending_signups (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              kind text NOT NULL CHECK (kind IN ('practice', 'patient')),
              email citext NOT NULL,
              payload_enc bytea NOT NULL,
              token_hash text NOT NULL UNIQUE,
              locale varchar(10) NOT NULL DEFAULT 'sr',
              expires_at timestamptz NOT NULL,
              consumed_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX pending_signups_email_idx ON pending_signups (email, created_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE staff_invitations (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              email citext NOT NULL,
              role text NOT NULL CHECK (role IN ('owner_admin', 'dentist', 'hygienist_assistant', 'reception', 'finance')),
              display_name text,
              token_hash text NOT NULL UNIQUE,
              invited_by_user_id uuid REFERENCES users(id),
              expires_at timestamptz NOT NULL,
              accepted_at timestamptz,
              accepted_user_id uuid REFERENCES users(id),
              revoked_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX staff_invitations_org_idx ON staff_invitations (organization_id, created_at)');
        DB::statement('ALTER TABLE staff_invitations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE staff_invitations FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON staff_invitations
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE staff_invitations');
        DB::statement('DROP TABLE pending_signups');
    }
};

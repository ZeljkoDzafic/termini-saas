<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// ADR T-0001 korak 4 (spec 003, capability `group_sessions`): grupni termin (trening, radionica). Termin-sesija je jedan
// red u `appointments` (osoblje i resursi se rezervisu JEDNOM, bez klijenta), a polaznici su redovi u
// `appointment_attendees`. `services.group_capacity` (NULL = individualna usluga) je najveci broj polaznika; popunjenost se
// provjerava pod zakljucavanjem reda sesije (GroupSessionService), jedan klijent moze imati samo jedno aktivno mjesto.
// Tabela je pod RLS-om biznisa.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE services ADD COLUMN group_capacity smallint CHECK (group_capacity IS NULL OR group_capacity BETWEEN 2 AND 200)');
        DB::statement(<<<'SQL'
            CREATE TABLE appointment_attendees (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              status text NOT NULL DEFAULT 'booked' CHECK (status IN ('booked', 'cancelled', 'attended', 'no_show')),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement("CREATE UNIQUE INDEX appointment_attendees_active_idx ON appointment_attendees (appointment_id, patient_identity_id) WHERE status <> 'cancelled'");
        DB::statement('CREATE INDEX appointment_attendees_patient_idx ON appointment_attendees (patient_identity_id)');
        DB::statement('ALTER TABLE appointment_attendees ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE appointment_attendees FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON appointment_attendees
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS appointment_attendees');
        DB::statement('ALTER TABLE services DROP COLUMN IF EXISTS group_capacity');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Ponavljajuci termini (serije). Serija je samo recept (ucestalost, kraj, izuzeci); svaki termin serije je OBICAN termin sa istom rezervacijom osoblja
// i resursa kao i svaki drugi (isti BookingService, EXCLUDE ostaje zadnja garancija), pa podsjetnici, racuni i otkazivanje rade po terminu.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE appointment_series (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              service_id uuid NOT NULL REFERENCES services(id),
              provider_id uuid NOT NULL REFERENCES providers(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              frequency text NOT NULL CHECK (frequency IN ('weekly', 'biweekly')),
              starts_at timestamptz NOT NULL,
              occurrences smallint CHECK (occurrences IS NULL OR occurrences BETWEEN 1 AND 52),
              until_date date,
              excluded_dates jsonb NOT NULL DEFAULT '[]'::jsonb,
              status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'cancelled')),
              created_by_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
              cancelled_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (occurrences IS NOT NULL OR until_date IS NOT NULL)
            )
            SQL);
        DB::statement('CREATE INDEX appointment_series_org_idx ON appointment_series (organization_id, status, starts_at)');
        DB::statement('CREATE INDEX appointment_series_patient_idx ON appointment_series (patient_identity_id)');
        DB::statement('ALTER TABLE appointment_series ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE appointment_series FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON appointment_series
              USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
        ");

        DB::statement('ALTER TABLE appointments ADD COLUMN series_id uuid REFERENCES appointment_series(id) ON DELETE SET NULL');
        DB::statement('ALTER TABLE appointments ADD COLUMN series_exception boolean NOT NULL DEFAULT false');
        DB::statement('CREATE INDEX appointments_series_idx ON appointments (series_id) WHERE series_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS appointments_series_idx');
        DB::statement('ALTER TABLE appointments DROP COLUMN IF EXISTS series_exception');
        DB::statement('ALTER TABLE appointments DROP COLUMN IF EXISTS series_id');
        DB::statement('DROP TABLE IF EXISTS appointment_series');
    }
};

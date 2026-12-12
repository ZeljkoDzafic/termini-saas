<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 006: rezervacija stola je red u `appointments` (bez pruzaoca i usluge; status, podsjetnici, depozit, otkazivanje i
// no-show koriste postojeci tok) + red u `table_reservations` sa podacima specificnim za sto (broj gostiju, smjena, povod,
// napomena, kontakt e-mail). Dodjela stola(ova) su redovi u `appointment_resources` (EXCLUDE). Lista cekanja je zasebna tabela
// jer `waitlist_entries` vezuje uslugu. Napomena (alergije/povod) i e-mail se cuvaju sifrovano, kao i ostali licni podaci klijenta.
return new class extends Migration
{
    private const array TABLES = ['table_reservations', 'table_waitlist_entries'];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE table_reservations (
              appointment_id uuid PRIMARY KEY REFERENCES appointments(id) ON DELETE CASCADE,
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              shift_id uuid REFERENCES table_shifts(id) ON DELETE SET NULL,
              party_size smallint NOT NULL CHECK (party_size BETWEEN 1 AND 100),
              channel text NOT NULL DEFAULT 'online' CHECK (channel IN ('online', 'staff', 'walk_in')),
              occasion text CHECK (occasion IS NULL OR occasion IN ('birthday', 'anniversary', 'business', 'date', 'other')),
              notes_enc bytea,
              guest_email_enc bytea,
              language text NOT NULL DEFAULT 'sr' CHECK (language IN ('bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en')),
              overbooked boolean NOT NULL DEFAULT false,
              arrived_at timestamptz,
              seated_at timestamptz,
              finished_at timestamptz,
              confirmation_sent_at timestamptz,
              reminder_sent_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX table_reservations_location_idx ON table_reservations (location_id, created_at)');
        DB::statement('CREATE INDEX table_reservations_shift_idx ON table_reservations (shift_id) WHERE shift_id IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE table_waitlist_entries (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              party_size smallint NOT NULL CHECK (party_size BETWEEN 1 AND 100),
              desired_date date NOT NULL,
              from_time time NOT NULL,
              to_time time NOT NULL,
              status text NOT NULL DEFAULT 'waiting' CHECK (status IN ('waiting', 'notified', 'booked', 'cancelled', 'expired')),
              guest_email_enc bytea,
              language text NOT NULL DEFAULT 'sr' CHECK (language IN ('bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en')),
              notified_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (from_time <= to_time)
            )
            SQL);
        DB::statement('CREATE INDEX table_waitlist_lookup_idx ON table_waitlist_entries (location_id, desired_date, status)');
        DB::statement("CREATE UNIQUE INDEX table_waitlist_active_idx ON table_waitlist_entries (location_id, patient_identity_id, desired_date, party_size) WHERE status IN ('waiting', 'notified')");

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

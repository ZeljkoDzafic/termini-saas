<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 006 (ADR T-0007): rezervacija stolova za restorane. Konfiguracija lokacije: zone (sala, terasa, basta), stolovi, susjedni
// stolovi (spajanje), smjene po danu, trajanje boravka po velicini drustva i podesavanja lokacije. SVAKI sto je i red u `resources`
// (resource_type = 'table'), pa dvostruku dodjelu stola brani postojeci `EXCLUDE USING gist` na `appointment_resources`.
// Sve tabele su pod RLS-om biznisa (ENABLE + FORCE); javni tok ih cita u tenant kontekstu (RunsInTenant), a prekidac
// `locations.table_booking_enabled` je jedini podatak koji javni imenik cita bez konteksta (locations nema RLS).
return new class extends Migration
{
    private const array TABLES = ['table_settings', 'dining_areas', 'dining_tables', 'table_adjacencies', 'table_shifts', 'table_dwell_rules'];

    public function up(): void
    {
        DB::statement('ALTER TABLE resources DROP CONSTRAINT IF EXISTS resources_resource_type_check');
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_resource_type_check CHECK (resource_type IN ('chair','room','equipment','table'))");
        DB::statement('ALTER TABLE locations ADD COLUMN table_booking_enabled boolean NOT NULL DEFAULT false');

        DB::statement(<<<'SQL'
            CREATE TABLE table_settings (
              location_id uuid PRIMARY KEY REFERENCES locations(id) ON DELETE CASCADE,
              organization_id uuid NOT NULL REFERENCES organizations(id),
              slot_interval_min smallint NOT NULL DEFAULT 15 CHECK (slot_interval_min BETWEEN 5 AND 120),
              buffer_min smallint NOT NULL DEFAULT 10 CHECK (buffer_min BETWEEN 0 AND 120),
              default_dwell_min smallint NOT NULL DEFAULT 90 CHECK (default_dwell_min BETWEEN 15 AND 480),
              max_party_size smallint NOT NULL DEFAULT 10 CHECK (max_party_size BETWEEN 1 AND 100),
              min_notice_minutes integer NOT NULL DEFAULT 60 CHECK (min_notice_minutes >= 0),
              max_advance_days smallint NOT NULL DEFAULT 60 CHECK (max_advance_days BETWEEN 1 AND 365),
              combine_tables boolean NOT NULL DEFAULT true,
              max_combined_tables smallint NOT NULL DEFAULT 3 CHECK (max_combined_tables BETWEEN 2 AND 6),
              overbooking_enabled boolean NOT NULL DEFAULT false,
              overbooking_percent smallint NOT NULL DEFAULT 10 CHECK (overbooking_percent BETWEEN 0 AND 50),
              auto_confirm boolean NOT NULL DEFAULT true,
              waitlist_enabled boolean NOT NULL DEFAULT true,
              deposit_enabled boolean NOT NULL DEFAULT false,
              deposit_per_person numeric(10,2) CHECK (deposit_per_person IS NULL OR deposit_per_person > 0),
              deposit_min_party smallint NOT NULL DEFAULT 6 CHECK (deposit_min_party BETWEEN 2 AND 100),
              no_show_grace_minutes smallint NOT NULL DEFAULT 15 CHECK (no_show_grace_minutes BETWEEN 0 AND 120),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE dining_areas (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 60),
              position smallint NOT NULL DEFAULT 0,
              active boolean NOT NULL DEFAULT true,
              preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX dining_areas_preset_key_idx ON dining_areas (organization_id, preset_key) WHERE preset_key IS NOT NULL');
        DB::statement('CREATE INDEX dining_areas_location_idx ON dining_areas (location_id, position)');

        DB::statement(<<<'SQL'
            CREATE TABLE dining_tables (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              area_id uuid NOT NULL REFERENCES dining_areas(id),
              resource_id uuid NOT NULL UNIQUE REFERENCES resources(id),
              label text NOT NULL CHECK (char_length(label) BETWEEN 1 AND 30),
              capacity_min smallint NOT NULL DEFAULT 1 CHECK (capacity_min BETWEEN 1 AND 100),
              capacity_max smallint NOT NULL CHECK (capacity_max BETWEEN 1 AND 100),
              combinable boolean NOT NULL DEFAULT true,
              active boolean NOT NULL DEFAULT true,
              position smallint NOT NULL DEFAULT 0,
              grid_x smallint CHECK (grid_x IS NULL OR grid_x BETWEEN 0 AND 100),
              grid_y smallint CHECK (grid_y IS NULL OR grid_y BETWEEN 0 AND 100),
              preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (capacity_min <= capacity_max),
              UNIQUE (location_id, label)
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX dining_tables_preset_key_idx ON dining_tables (organization_id, preset_key) WHERE preset_key IS NOT NULL');
        DB::statement('CREATE INDEX dining_tables_area_idx ON dining_tables (area_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE table_adjacencies (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              table_id uuid NOT NULL REFERENCES dining_tables(id) ON DELETE CASCADE,
              adjacent_table_id uuid NOT NULL REFERENCES dining_tables(id) ON DELETE CASCADE,
              UNIQUE (table_id, adjacent_table_id),
              CHECK (table_id < adjacent_table_id)
            )
            SQL);
        DB::statement('CREATE INDEX table_adjacencies_adjacent_idx ON table_adjacencies (adjacent_table_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE table_shifts (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              weekday smallint NOT NULL CHECK (weekday BETWEEN 1 AND 7),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 60),
              starts_at time NOT NULL,
              last_seating_at time NOT NULL,
              ends_at time NOT NULL,
              max_covers smallint CHECK (max_covers IS NULL OR max_covers > 0),
              active boolean NOT NULL DEFAULT true,
              preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (starts_at <= last_seating_at AND last_seating_at <= ends_at)
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX table_shifts_preset_key_idx ON table_shifts (organization_id, preset_key) WHERE preset_key IS NOT NULL');
        DB::statement('CREATE INDEX table_shifts_location_idx ON table_shifts (location_id, weekday, starts_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE table_dwell_rules (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id),
              party_min smallint NOT NULL CHECK (party_min BETWEEN 1 AND 100),
              party_max smallint NOT NULL CHECK (party_max BETWEEN 1 AND 100),
              duration_min smallint NOT NULL CHECK (duration_min BETWEEN 15 AND 480),
              preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (party_min <= party_max),
              EXCLUDE USING gist (location_id WITH =, int4range(party_min::int, party_max::int, '[]') WITH &&)
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX table_dwell_rules_preset_key_idx ON table_dwell_rules (organization_id, preset_key) WHERE preset_key IS NOT NULL');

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

        DB::statement('ALTER TABLE locations DROP COLUMN IF EXISTS table_booking_enabled');
        DB::statement("DELETE FROM resources WHERE resource_type = 'table'");
        DB::statement('ALTER TABLE resources DROP CONSTRAINT IF EXISTS resources_resource_type_check');
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_resource_type_check CHECK (resource_type IN ('chair','room','equipment'))");
    }
};

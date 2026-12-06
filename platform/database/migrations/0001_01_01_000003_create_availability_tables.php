<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 03 "Radno vrijeme, zatvaranja i odsustva". Sve tabele koriste
// daterange/tstzrange i/ili CHECK izraze koje Schema Builder ne pokriva, pa idu kroz
// DB::statement() radi vjernosti izvornoj shemi.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            CREATE TABLE location_opening_hours (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid NOT NULL REFERENCES locations(id) ON DELETE CASCADE,
              weekday smallint NOT NULL CHECK (weekday BETWEEN 0 AND 6),
              opens_at time,
              closes_at time,
              effective_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
              note text,
              CHECK (opens_at < closes_at)
            )
        ');

        DB::statement("
            CREATE TABLE location_closures (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id),
              closure_type text NOT NULL
                CHECK (closure_type IN ('annual_leave','public_holiday','renovation','other')),
              period tstzrange NOT NULL,
              public_message jsonb NOT NULL DEFAULT '{}',
              blocks_booking boolean NOT NULL DEFAULT true,
              published boolean NOT NULL DEFAULT false,
              substitute_location_id uuid REFERENCES locations(id),
              created_by uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (lower(period) < upper(period))
            )
        ");

        DB::statement("
            CREATE TABLE provider_absences (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              provider_id uuid NOT NULL REFERENCES providers(id),
              organization_id uuid REFERENCES organizations(id),
              absence_type text NOT NULL
                CHECK (absence_type IN ('annual_leave','sick','training','other')),
              slot tstzrange NOT NULL,
              visibility text NOT NULL DEFAULT 'busy_mask_only'
                CHECK (visibility IN ('busy_mask_only','details')),
              cross_practice_shared boolean NOT NULL DEFAULT false,
              note text,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (lower(slot) < upper(slot))
            )
        ");

        DB::statement('
            CREATE TABLE engagement_schedules (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              engagement_id uuid NOT NULL REFERENCES provider_engagements(id) ON DELETE CASCADE,
              location_id uuid REFERENCES locations(id),
              weekday smallint NOT NULL CHECK (weekday BETWEEN 0 AND 6),
              starts_at time NOT NULL,
              ends_at time NOT NULL,
              effective_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
              CHECK (starts_at < ends_at)
            )
        ');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS engagement_schedules');
        DB::statement('DROP TABLE IF EXISTS provider_absences');
        DB::statement('DROP TABLE IF EXISTS location_closures');
        DB::statement('DROP TABLE IF EXISTS location_opening_hours');
    }
};

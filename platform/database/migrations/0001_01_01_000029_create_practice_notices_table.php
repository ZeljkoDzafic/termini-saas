<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 08 (practice_notices) + RLS sekcija.
//
// Obavjestenje ordinacije pacijentima (npr. promjena radnog vremena, neradni dan): tekst pise
// vlasnik, salje se kroz kaskadu kanala (opt-in vazi kao i za podsjetnike), jednom po pacijentu.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE practice_notices (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              body text NOT NULL CHECK (char_length(body) BETWEEN 5 AND 320),
              audience text NOT NULL CHECK (audience IN ('all', 'upcoming')),
              range_from date,
              range_to date,
              created_by_user_id uuid REFERENCES users(id),
              recipients integer NOT NULL DEFAULT 0,
              sent integer NOT NULL DEFAULT 0,
              status text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'sending', 'done')),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('ALTER TABLE practice_notices ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE practice_notices FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON practice_notices
              USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
              WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE practice_notices');
    }
};

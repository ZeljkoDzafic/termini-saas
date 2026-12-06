<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcije 02/05 (locations.description, practice_team_members, practice_media) + RLS.
//
// Javni profil ordinacije: opis "O ordinaciji", logo, naslovna slika, galerija, profilne slike
// stomatologa i ostali tim (stomatoloske sestre, asistenti, higijenicari, zubni tehnicari,
// recepcija). Clan tima NE mora imati nalog (`user_id` je opcion): sestra se prikazuje na profilu
// i kad ne koristi aplikaciju.
//
// Slike su JAVNE po namjeni, ali se isporucuju samo kad je lokacija javno vidljiva
// (PracticeMediaController). Server ih pri uploadu ponovo kodira i smanjuje (PracticeMediaService).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE locations ADD COLUMN description text');

        DB::statement(<<<'SQL'
            CREATE TABLE practice_team_members (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id) ON DELETE CASCADE,
              user_id uuid REFERENCES users(id),
              display_name text NOT NULL,
              role text NOT NULL CHECK (role IN ('dental_nurse', 'assistant', 'hygienist', 'dental_technician', 'reception', 'manager', 'other')),
              title text,
              short_bio text,
              public boolean NOT NULL DEFAULT true,
              sort smallint NOT NULL DEFAULT 0,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX practice_team_members_org_idx ON practice_team_members (organization_id, location_id, sort)');

        DB::statement(<<<'SQL'
            CREATE TABLE practice_media (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              location_id uuid REFERENCES locations(id) ON DELETE CASCADE,
              kind text NOT NULL CHECK (kind IN ('logo', 'cover', 'gallery', 'portrait', 'team')),
              provider_id uuid REFERENCES providers(id) ON DELETE CASCADE,
              team_member_id uuid REFERENCES practice_team_members(id) ON DELETE CASCADE,
              object_key text NOT NULL,
              mime_type text NOT NULL CHECK (mime_type IN ('image/jpeg', 'image/png')),
              width integer NOT NULL,
              height integer NOT NULL,
              caption text,
              sort smallint NOT NULL DEFAULT 0,
              created_at timestamptz NOT NULL DEFAULT now(),
              CHECK (kind <> 'portrait' OR provider_id IS NOT NULL),
              CHECK (kind <> 'team' OR team_member_id IS NOT NULL)
            )
            SQL);
        DB::statement('CREATE INDEX practice_media_org_idx ON practice_media (organization_id, location_id, kind, sort)');

        foreach (['practice_team_members', 'practice_media'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
                SQL);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE practice_media');
        DB::statement('DROP TABLE practice_team_members');
        DB::statement('ALTER TABLE locations DROP COLUMN description');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 05 (CRM) + RLS sekcija.
//
// CRM klijenata (paritet sa Fresha/Booksy/TerminPlus): oznake, bilješke, program lojalnosti
// (bodovi), segmenti, evidencija nedolazaka sa blokadom online zakazivanja i pristanak za
// marketing poruke (rođendanska čestitka, masovne obavijesti).
//
// Klijent je i dalje globalni patient_identity; sve ovdje je vlasništvo biznisa (organization_id +
// RLS). Bilješke su šifrovane (body_enc) jer mogu sadržavati lične podatke. Dnevnik lojalnosti je
// samo za dopisivanje (trigger), stanje bodova je zbir dnevnika i keširano u
// organization_patient_records.loyalty_points. Brojači posjeta/nedolazaka održavaju servisi.
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['crm_settings', 'client_tags', 'client_tag_assignments', 'client_notes', 'loyalty_ledger', 'client_segments'];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE crm_settings (
              organization_id uuid PRIMARY KEY REFERENCES organizations(id),
              loyalty_enabled boolean NOT NULL DEFAULT false,
              loyalty_points_per_visit integer NOT NULL DEFAULT 10 CHECK (loyalty_points_per_visit BETWEEN 0 AND 10000),
              loyalty_redeem_threshold integer NOT NULL DEFAULT 100 CHECK (loyalty_redeem_threshold BETWEEN 1 AND 1000000),
              birthday_greeting_enabled boolean NOT NULL DEFAULT false,
              birthday_bonus_points integer NOT NULL DEFAULT 0 CHECK (birthday_bonus_points BETWEEN 0 AND 10000),
              no_show_block_threshold smallint CHECK (no_show_block_threshold IS NULL OR no_show_block_threshold BETWEEN 1 AND 50),
              no_show_window_days smallint NOT NULL DEFAULT 180 CHECK (no_show_window_days BETWEEN 1 AND 1095),
              updated_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE client_tags (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 40),
              color text NOT NULL DEFAULT 'gray' CHECK (color IN ('gray', 'primary', 'success', 'warning', 'danger', 'info')),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, name)
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE client_tag_assignments (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              tag_id uuid NOT NULL REFERENCES client_tags(id) ON DELETE CASCADE,
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, patient_identity_id, tag_id)
            )
            SQL);
        DB::statement('CREATE INDEX client_tag_assignments_client_idx ON client_tag_assignments (organization_id, patient_identity_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE client_notes (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
              author_user_id uuid REFERENCES users(id),
              body_enc bytea NOT NULL,
              pinned boolean NOT NULL DEFAULT false,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX client_notes_client_idx ON client_notes (organization_id, patient_identity_id, created_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE loyalty_ledger (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
              points integer NOT NULL CHECK (points <> 0),
              reason text NOT NULL CHECK (reason IN ('visit', 'birthday', 'manual', 'redeem')),
              note text,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX loyalty_ledger_client_idx ON loyalty_ledger (organization_id, patient_identity_id, created_at)');
        // Jedna nagrada za posjetu po terminu: ponovljen poziv (npr. dvostruko zavrsavanje) ne dupla bodove.
        DB::statement("CREATE UNIQUE INDEX loyalty_ledger_visit_once ON loyalty_ledger (appointment_id) WHERE reason = 'visit'");
        DB::statement(<<<'SQL'
            CREATE FUNCTION loyalty_ledger_append_only() RETURNS trigger AS $$
            BEGIN
              RAISE EXCEPTION 'loyalty_ledger je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER loyalty_ledger_append_only BEFORE UPDATE OR DELETE ON loyalty_ledger FOR EACH ROW EXECUTE FUNCTION loyalty_ledger_append_only()');

        DB::statement(<<<'SQL'
            CREATE TABLE client_segments (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
              rules jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(rules) = 'object'),
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX client_segments_org_idx ON client_segments (organization_id, name)');

        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN visit_count integer NOT NULL DEFAULT 0 CHECK (visit_count >= 0)');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN last_visit_at timestamptz');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN no_show_count integer NOT NULL DEFAULT 0 CHECK (no_show_count >= 0)');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN last_no_show_at timestamptz');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN loyalty_points integer NOT NULL DEFAULT 0 CHECK (loyalty_points >= 0)');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN marketing_opt_in boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN marketing_opt_in_at timestamptz');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN online_booking_blocked boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN booking_block_reason text');
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN birthday_greeted_year smallint');

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['birthday_greeted_year', 'booking_block_reason', 'online_booking_blocked', 'marketing_opt_in_at', 'marketing_opt_in', 'loyalty_points', 'last_no_show_at', 'no_show_count', 'last_visit_at', 'visit_count'] as $column) {
            DB::statement("ALTER TABLE organization_patient_records DROP COLUMN {$column}");
        }

        DB::statement('DROP TABLE client_segments');
        DB::statement('DROP TABLE loyalty_ledger');
        DB::statement('DROP FUNCTION loyalty_ledger_append_only()');
        DB::statement('DROP TABLE client_notes');
        DB::statement('DROP TABLE client_tag_assignments');
        DB::statement('DROP TABLE client_tags');
        DB::statement('DROP TABLE crm_settings');
    }
};

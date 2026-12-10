<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (message_*, bulk_messages) + RLS sekcija.
//
// Prepiska klijent <-> biznis uz termin, sabloni poruka i masovne obavijesti segmentu klijenata.
//   - message_threads: jedan razgovor po terminu (appointment_id) ili slobodan (npr. iz kartona);
//   - messages: tekst je SIFROVAN (body_enc, moze sadrzavati licne podatke) i nikad se ne salje kroz
//     SMS/OTT kanale — kanal nosi samo obavijest sa potpisanim linkom na stranicu razgovora;
//   - message_templates: tekstovi koje osoblje ubacuje u odgovor ili masovnu obavijest;
//   - bulk_messages: masovna obavijest segmentu; salje se ISKLJUCIVO klijentima sa pristankom za marketing
//     (organization_patient_records.marketing_opt_in) i kroz kanale koje je klijent odobrio.
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['message_templates', 'message_threads', 'messages', 'bulk_messages'];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE message_templates (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
              body text NOT NULL CHECK (char_length(body) BETWEEN 1 AND 1000),
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, name)
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE message_threads (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
              appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
              subject text CHECK (subject IS NULL OR char_length(subject) <= 120),
              status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
              last_message_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX message_threads_org_idx ON message_threads (organization_id, status, last_message_at)');
        DB::statement('CREATE UNIQUE INDEX message_threads_appointment_idx ON message_threads (appointment_id) WHERE appointment_id IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE messages (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              thread_id uuid NOT NULL REFERENCES message_threads(id) ON DELETE CASCADE,
              direction text NOT NULL CHECK (direction IN ('out', 'in')),
              body_enc bytea NOT NULL,
              author_user_id uuid REFERENCES users(id),
              notified boolean NOT NULL DEFAULT false,
              read_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX messages_thread_idx ON messages (thread_id, created_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE bulk_messages (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              segment_id uuid REFERENCES client_segments(id) ON DELETE SET NULL,
              body text NOT NULL CHECK (char_length(body) BETWEEN 1 AND 1000),
              status text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'sending', 'done')),
              recipients integer NOT NULL DEFAULT 0 CHECK (recipients >= 0),
              sent integer NOT NULL DEFAULT 0 CHECK (sent >= 0),
              failed integer NOT NULL DEFAULT 0 CHECK (failed >= 0),
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              completed_at timestamptz
            )
            SQL);
        DB::statement('CREATE INDEX bulk_messages_org_idx ON bulk_messages (organization_id, created_at)');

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
        DB::statement('DROP TABLE bulk_messages');
        DB::statement('DROP TABLE messages');
        DB::statement('DROP TABLE message_threads');
        DB::statement('DROP TABLE message_templates');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcije 06 (calendar_*), 03 (provider_absences) + RLS sekcija.
//
// Kalendar osoblja u Google/Apple/Outlook:
//   - calendar_feed_tokens: ICS feed po pruzaocu iza TAJNOG, opozivog tokena (u bazi samo SHA-256 hash;
//     sam token se prikaze jednom pri izdavanju). Feed je ogranicen na termine jednog biznisa.
//     Anonimni kalendarski klijent poznaje samo token, pa pored tenant_isolation politike postoji
//     SELECT politika `token_lookup` (sesijski parametar termini.calendar_feed_token_hash) — ista
//     ideja kao code_lookup na booking_links.
//   - calendar_connections: veza pruzaoca sa vanjskim kalendarom (Google), OAuth tokeni SIFROVANI
//     (kolone *_enc), iza feature flag-a (config/calendar_sync.php); bez kredencijala u repou.
//   - calendar_event_links: koji je termin kojem vanjskom dogadjaju odgovara (idempotentna sinhronizacija).
//   - provider_absences.source/external_id: zauzece uvezeno iz vanjskog kalendara postaje odsustvo
//     pruzaoca (busy_mask_only), pa postojeci AvailabilityEngine ne nudi taj termin.
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['calendar_feed_tokens', 'calendar_connections', 'calendar_event_links'];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE calendar_feed_tokens (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              provider_id uuid NOT NULL REFERENCES providers(id),
              token_hash text NOT NULL UNIQUE CHECK (token_hash ~ '^[0-9a-f]{64}$'),
              label text NOT NULL CHECK (char_length(label) BETWEEN 1 AND 80),
              created_by_user_id uuid REFERENCES users(id),
              last_used_at timestamptz,
              revoked_at timestamptz,
              created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX calendar_feed_tokens_org_idx ON calendar_feed_tokens (organization_id, provider_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE calendar_connections (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              provider_id uuid NOT NULL REFERENCES providers(id),
              kind text NOT NULL CHECK (kind IN ('google')),
              external_calendar_id text NOT NULL DEFAULT 'primary',
              access_token_enc bytea,
              refresh_token_enc bytea,
              token_expires_at timestamptz,
              push_enabled boolean NOT NULL DEFAULT true,
              pull_enabled boolean NOT NULL DEFAULT true,
              status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'error', 'disconnected')),
              last_synced_at timestamptz,
              last_error text,
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, provider_id, kind)
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE calendar_event_links (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              connection_id uuid NOT NULL REFERENCES calendar_connections(id) ON DELETE CASCADE,
              appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
              external_event_id text NOT NULL,
              synced_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (connection_id, appointment_id)
            )
            SQL);

        DB::statement('ALTER TABLE provider_absences ADD COLUMN source text CHECK (source IS NULL OR source IN (\'google\'))');
        DB::statement('ALTER TABLE provider_absences ADD COLUMN external_id text');
        DB::statement('CREATE UNIQUE INDEX provider_absences_external_idx ON provider_absences (provider_id, source, external_id) WHERE source IS NOT NULL');

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
                SQL);
        }

        DB::statement(<<<'SQL'
            CREATE POLICY token_lookup ON calendar_feed_tokens FOR SELECT
              USING (token_hash = NULLIF(current_setting('termini.calendar_feed_token_hash', true), ''))
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX provider_absences_external_idx');
        DB::statement('ALTER TABLE provider_absences DROP COLUMN external_id');
        DB::statement('ALTER TABLE provider_absences DROP COLUMN source');
        DB::statement('DROP TABLE calendar_event_links');
        DB::statement('DROP TABLE calendar_connections');
        DB::statement('DROP TABLE calendar_feed_tokens');
    }
};

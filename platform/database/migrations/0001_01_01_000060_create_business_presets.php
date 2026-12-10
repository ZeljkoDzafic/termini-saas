<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql: konfigurabilni presetovi djelatnosti (spec 005).
//
//   - preset_key na entitetima koje preset kreira (usluge, resursi, sabloni poruka, paketi, oznake):
//     stabilan kljuc "<preset>:<kod>" cini ponovnu primjenu idempotentnom (parcijalni UNIQUE indeks);
//   - preset_flags: globalni (platformski) prekidac po presetu, NIJE tenant tabela;
//   - custom_presets: vlastiti preset biznisa (sacuvan iz trenutne konfiguracije ili uvezen iz JSON-a);
//   - preset_applications: dnevnik primjena (sta je ukljuceno, sta je preskoceno i zasto);
//   - preset_forms: obrasci prvog dolaska i CRM polja koje preset definise (bez medicinskih pitanja
//     osim opcionog zdravstvenog upitnika uz saglasnost, vidi PresetValidator).
return new class extends Migration
{
    /** @var list<string> */
    private array $keyed = ['services', 'resources', 'message_templates', 'service_packages', 'client_tags'];

    /** @var list<string> */
    private array $tenantTables = ['custom_presets', 'preset_applications', 'preset_forms'];

    public function up(): void
    {
        foreach ($this->keyed as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120)");
            DB::statement("CREATE UNIQUE INDEX {$table}_preset_key_idx ON {$table} (organization_id, preset_key) WHERE preset_key IS NOT NULL");
        }

        DB::statement(<<<'SQL'
            CREATE TABLE preset_flags (
              preset_key text PRIMARY KEY CHECK (preset_key ~ '^[a-z][a-z0-9_]{1,39}$'),
              enabled boolean NOT NULL DEFAULT true,
              updated_by_user_id uuid REFERENCES users(id),
              updated_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE custom_presets (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              preset_key text NOT NULL CHECK (preset_key ~ '^custom_[a-z0-9_]{1,32}$'),
              name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
              definition jsonb NOT NULL,
              created_by_user_id uuid REFERENCES users(id),
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, preset_key)
            )
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE preset_applications (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              preset_key text NOT NULL,
              sections jsonb NOT NULL DEFAULT '[]',
              groups jsonb NOT NULL DEFAULT '[]',
              summary jsonb NOT NULL DEFAULT '{}',
              applied_by_user_id uuid REFERENCES users(id),
              applied_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
        DB::statement('CREATE INDEX preset_applications_org_idx ON preset_applications (organization_id, preset_key, applied_at)');

        DB::statement(<<<'SQL'
            CREATE TABLE preset_forms (
              id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
              organization_id uuid NOT NULL REFERENCES organizations(id),
              preset_key text NOT NULL,
              form_key text NOT NULL CHECK (form_key ~ '^[a-z][a-z0-9_]{1,39}$'),
              definition jsonb NOT NULL,
              created_at timestamptz NOT NULL DEFAULT now(),
              UNIQUE (organization_id, preset_key, form_key)
            )
            SQL);

        foreach ($this->tenantTables as $table) {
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
        foreach (array_reverse($this->tenantTables) as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }

        DB::statement('DROP TABLE IF EXISTS preset_flags');

        foreach ($this->keyed as $table) {
            DB::statement("DROP INDEX IF EXISTS {$table}_preset_key_idx");
            DB::statement("ALTER TABLE {$table} DROP COLUMN IF EXISTS preset_key");
        }
    }
};

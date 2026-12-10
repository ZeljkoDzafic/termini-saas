<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (organizations). Spec 005 O-stavka: filter djelatnosti u javnom imeniku.
//
// `organizations.activity_keys` su kljucevi VGRADJENIH preseta koje je biznis primijenio (salon, nails, physio ...;
// custom_* se ne upisuju jer nisu javni pojam). Kolona je na organizations (nema RLS) a ne u preset_applications
// (RLS), da javni imenik ne treba tenant kontekst. Odrzava je PresetApplier pri primjeni preseta.
// Prepis starih primjena ide po biznisu u transakciji sa RLS varijablom (preset_applications je pod FORCE RLS).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE organizations ADD COLUMN activity_keys text[] NOT NULL DEFAULT '{}'");
        DB::statement('CREATE INDEX organizations_activity_keys_idx ON organizations USING gin (activity_keys)');

        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            DB::transaction(function () use ($organizationId): void {
                DB::statement("SELECT set_config('termini.organization_id', ?, true)", [$organizationId]);
                DB::statement(<<<'SQL'
                    UPDATE organizations o SET activity_keys = COALESCE((
                        SELECT array_agg(DISTINCT pa.preset_key ORDER BY pa.preset_key)
                        FROM preset_applications pa
                        WHERE pa.organization_id = o.id AND pa.preset_key NOT LIKE 'custom\_%'
                    ), '{}')
                    WHERE o.id = ?::uuid
                    SQL, [$organizationId]);
            });
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS organizations_activity_keys_idx');
        DB::statement('ALTER TABLE organizations DROP COLUMN IF EXISTS activity_keys');
    }
};

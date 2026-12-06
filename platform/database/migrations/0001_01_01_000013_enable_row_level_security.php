<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 13 "Row Level Security".
//
// Kontrakt: aplikacija mora izvrsiti `SET LOCAL dentalhub.organization_id = '<uuid>'` na
// pocetku SVAKE tenant transakcije (Laravel middleware, prije bilo kog upita nad tabelama
// ispod). Laravel global scope nad organization_id je pomoc za ergonomiju upita, NIJE
// zamjena za RLS - global scope se lako zaobidje (raw query, zaboravljen scope, drugi
// kontekst), RLS ne.
//
// Politika je default-deny: ako `dentalhub.organization_id` nije postavljen,
// NULLIF(..., '') je obavezan, ne kozmetika: current_setting(x, true) vraca NULL samo ako
// varijabla NIKAD nije postavljena u sesiji, a PRAZAN STRING ako je postavljena pa resetovana.
// Bez NULLIF-a, ''::uuid baca "invalid input syntax for type uuid" i svaki upit nad zasticenom
// tabelom vraca 500 umjesto praznog rezultata. Sa NULLIF-om su oba slucaja fail-closed (0 redova).
// current_setting vraca NULL, poredjenje organization_id = NULL je NULL (nije TRUE), pa red
// nije vidljiv.
//
// RLS namjerno NE pokriva cross-tenant citanje kroz consent_grants. To ostaje na
// policy/aplikacionom sloju - vidi napomenu u db/schema.sql sekciji 13.
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'organization_patient_records',
        'encounters',
        'clinical_notes',
        'allergies',
        'tooth_events',
        'documents',
        'appointments',
        'triage_assessments',
        'medications',
        'conditions',
        'observations',
        'treatment_plans',
        'procedures',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
                  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
                  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
            ");
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};

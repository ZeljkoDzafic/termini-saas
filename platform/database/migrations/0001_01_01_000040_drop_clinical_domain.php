<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 003 (Termini v2): jezgro je preuzeto iz dental-saas, ali Termini su zakazivanje za
// uslužne djelatnosti, bez kliničkog kartona. Ove tabele (i njihove RLS politike, indeksi i
// trigeri, koji nestaju zajedno s tabelom) zato se uklanjaju u jednom, vidljivom koraku umjesto
// izmjene starih migracija. Klinički moduli ostaju u dental-saas (Moj Zubar).
//
// Zadržano: consent_grants (opšti GDPR pristanci; na njih pokazuje access_audit_logs) i
// guardianships (roditelj/staratelj za maloljetnog klijenta).
return new class extends Migration
{
    /** Redoslijed: prvo tabele koje pokazuju na druge. */
    private const array TABLES = [
        'emergency_routing_logs',
        'emergency_duty_shifts',
        'triage_assessments',
        'treatment_consents',
        'lab_orders',
        'procedures',
        'tooth_events',
        'treatment_plans',
        'observations',
        'conditions',
        'medications',
        'allergies',
        'clinical_notes',
        'encounters',
        'practice_invitations',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table} CASCADE");
        }

        DB::statement('DROP FUNCTION IF EXISTS treatment_consents_immutable()');
    }

    public function down(): void
    {
        // Namjerno jednosmjerno: klinički domen se ne vraća u Termini. Za povratak koristi
        // granu legacy/mvp-v1 ili dental-saas.
    }
};

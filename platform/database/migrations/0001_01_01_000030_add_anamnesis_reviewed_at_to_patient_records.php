<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 05 (organization_patient_records.anamnesis_reviewed_at).
//
// Anamneza (alergije, lijekovi, stanja vazna za zahvat) mora biti svjeza: karton upozorava kad
// je zadnji pregled stariji od godinu dana ili ga nikad nije bilo. Postavlja ga stomatolog
// akcijom "Anamneza pregledana" ili prihvatanje samoprijave (pacijent je upravo popunio upitnik).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE organization_patient_records ADD COLUMN anamnesis_reviewed_at timestamptz');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organization_patient_records DROP COLUMN anamnesis_reviewed_at');
    }
};

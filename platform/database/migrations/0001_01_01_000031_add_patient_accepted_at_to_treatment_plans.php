<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (treatment_plans.patient_accepted_at).
//
// Pacijent prihvata predlozeni plan terapije (sa predracunom) u svom portalu. Datum prihvatanja
// je odvojen od statusa: status 'accepted' moze postaviti i osoblje (npr. potpis na papiru).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE treatment_plans ADD COLUMN patient_accepted_at timestamptz');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE treatment_plans DROP COLUMN patient_accepted_at');
    }
};

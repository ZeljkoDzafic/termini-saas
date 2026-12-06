<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (appointments.patient_confirmed_at).
//
// Spec 002 PX-14: pacijent potvrdjuje dolazak linkom iz podsjetnika. Status termina ostaje
// `confirmed` (to je potvrda ORDINACIJE da su resursi rezervisani, Ustav §5); potvrda PACIJENTA je
// odvojena cinjenica sa vremenom, da recepcija zna koga jos treba nazvati.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE appointments ADD COLUMN patient_confirmed_at timestamptz');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointments DROP COLUMN patient_confirmed_at');
    }
};

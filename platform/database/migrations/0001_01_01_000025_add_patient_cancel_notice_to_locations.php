<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 03 (locations.patient_cancel_notice_hours).
//
// Spec 002 UX-06 / PX-07: pacijent otkazuje termin u portalu najkasnije N sati prije pocetka.
// Rok je po LOKACIJI (lokacije iste ordinacije mogu imati razlicita pravila), 0-168 sati,
// podrazumijevano 24. Poslije roka pacijent mora nazvati ordinaciju.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE locations ADD COLUMN patient_cancel_notice_hours smallint NOT NULL DEFAULT 24');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_patient_cancel_notice_hours_check CHECK (patient_cancel_notice_hours BETWEEN 0 AND 168)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE locations DROP COLUMN patient_cancel_notice_hours');
    }
};

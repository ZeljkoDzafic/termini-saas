<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 03 (locations.widget_origins).
//
// Spec 002 PX-19: widget za sajt ordinacije cita javne usluge i slobodna vremena preko CORS-a.
// Odgovor dobija Access-Control-Allow-Origin SAMO za origin-e koje je ordinacija registrovala
// (npr. ["https://osmijeh.ba"]); ostali sajtovi ne mogu koristiti podatke iz browsera.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE locations ADD COLUMN widget_origins jsonb NOT NULL DEFAULT '[]'");
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_widget_origins_array_check CHECK (jsonb_typeof(widget_origins) = 'array')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE locations DROP COLUMN widget_origins');
    }
};

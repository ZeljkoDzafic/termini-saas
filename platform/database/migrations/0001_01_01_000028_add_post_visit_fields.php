<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcije 03 (locations.google_review_url) i 06 (services.aftercare_instructions).
//
// Spec 002, poslije posjete: pacijent dobija zahvalnicu sa linkom za ocjenu. Zadovoljnom
// pacijentu (4-5 zvjezdica) se nudi i Google recenzija ordinacije, ako je link unesen. Upute
// nakon zahvata se prikazuju SAMO na stranici iza potpisanog linka, nikad u samoj poruci
// (pravilo 7: poruka kroz treceg procesora ne otkriva vrstu zahvata).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE locations ADD COLUMN google_review_url text');
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_google_review_url_check CHECK (google_review_url IS NULL OR google_review_url ~ '^https://')");
        DB::statement('ALTER TABLE services ADD COLUMN aftercare_instructions text');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE locations DROP COLUMN google_review_url');
        DB::statement('ALTER TABLE services DROP COLUMN aftercare_instructions');
    }
};

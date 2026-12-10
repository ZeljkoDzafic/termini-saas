<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 04 (services). Boja usluge u kalendaru (opciono, #RRGGBB). Nema uticaja na dostupnost.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE services ADD COLUMN color varchar(7) CHECK (color IS NULL OR color ~ '^#[0-9a-fA-F]{6}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE services DROP COLUMN IF EXISTS color');
    }
};

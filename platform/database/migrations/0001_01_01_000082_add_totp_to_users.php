<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (users). Port iz dental-saas PX-34: TOTP (aplikacija za provjeru) kao drugi faktor osoblja.
// Tajna i recovery kodovi su aplikativno sifrovani (Eloquent `encrypted` cast); recovery kodovi su dodatno
// heshirani (Filament AppAuthentication), pa ni dump baze ne otkriva upotrebljiv kod.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN app_authentication_secret text');
        DB::statement('ALTER TABLE users ADD COLUMN app_authentication_recovery_codes text');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP COLUMN app_authentication_recovery_codes');
        DB::statement('ALTER TABLE users DROP COLUMN app_authentication_secret');
    }
};

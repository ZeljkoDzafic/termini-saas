<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (users).
//
// Dvostepena prijava osoblja u panele (Filament EmailAuthentication): jednokratni kod na e-mail.
// `has_email_authentication` = korisnik je potvrdio e-mail kod i od tada ga panel trazi pri svakoj
// prijavi. Obaveznost za sve osoblje odredjuje config('auth.staff_mfa_required').
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN has_email_authentication boolean NOT NULL DEFAULT false');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP COLUMN has_email_authentication');
    }
};

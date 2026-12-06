<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (users).
//
// Dvostepena prijava po korisniku. Zajedno sa postojecom `mfa_required` daje tri stanja koja
// platformski admin bira u panelu (Korisnici) ili komandom `users:mfa`:
//   - oba false: vazi globalno pravilo config('auth.staff_mfa_required') (osoblje mora, pacijent ne)
//   - mfa_required: kod se trazi uvijek, bez obzira na globalno pravilo
//   - mfa_exempt: kod se NE trazi ni kad je globalno pravilo ukljuceno (npr. demo nalog sa
//     adresom na koju e-mail kod ne moze stici)
// Oba true nema smisla, pa ih CHECK iskljucuje.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN mfa_exempt boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_mfa_flags_check CHECK (NOT (mfa_required AND mfa_exempt))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_mfa_flags_check');
        DB::statement('ALTER TABLE users DROP COLUMN mfa_exempt');
    }
};

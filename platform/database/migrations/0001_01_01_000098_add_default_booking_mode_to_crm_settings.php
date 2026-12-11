<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Spec 003 C02 (T-02): zadani nacin potvrde termina na nivou biznisa. Svaka usluga i dalje ima svoj `booking_mode`
// (direct / indirect / staff_only); ovo je samo PREDLOZENA vrijednost za NOVE usluge u formi usluge. Postojece usluge i
// preseti se ne mijenjaju. `staff_only` namjerno nije dozvoljen kao zadani (to je izuzetak po usluzi, ne pravilo biznisa).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE crm_settings ADD COLUMN default_booking_mode text NOT NULL DEFAULT 'direct' CHECK (default_booking_mode IN ('direct', 'indirect'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE crm_settings DROP COLUMN IF EXISTS default_booking_mode');
    }
};

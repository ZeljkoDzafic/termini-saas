<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 03 (locations). Spec 003 T-03, preneseno iz Termini MVP-a (v1):
// pravila online rezervacije po lokaciji. Vaze za sve javne kanale (stranica za zakazivanje,
// vidzet, javni API) — provjerava ih SlotDiscoveryService::publicFreeSlots(). Osoblje u panelu
// i dalje moze upisati termin mimo ovih pravila (telefonski dogovor).
//   - booking_min_notice_minutes: najmanje toliko minuta prije pocetka (ranije zakucanih 30);
//   - booking_max_advance_days: najvise toliko dana unaprijed.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE locations ADD COLUMN booking_min_notice_minutes integer NOT NULL DEFAULT 30');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_booking_min_notice_minutes_check CHECK (booking_min_notice_minutes BETWEEN 0 AND 10080)');
        DB::statement('ALTER TABLE locations ADD COLUMN booking_max_advance_days integer NOT NULL DEFAULT 90');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_booking_max_advance_days_check CHECK (booking_max_advance_days BETWEEN 1 AND 730)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE locations DROP COLUMN booking_max_advance_days');
        DB::statement('ALTER TABLE locations DROP COLUMN booking_min_notice_minutes');
    }
};

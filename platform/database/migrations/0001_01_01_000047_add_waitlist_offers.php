<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (waitlist_entries).
//
// Automatska ponuda oslobodjenog termina sa liste cekanja: kad se termin otkaze ili klijent ne
// dodje, prvi kandidat (usluga + lokacija + zeljeni period) dobija poruku sa potpisanim linkom.
// Ponuda pamti konkretan slot i osoblje (offered_slot/offered_provider_id) i rok (offer_expires_at);
// ako klijent odbije ili rok istekne, isti slot se nudi sljedecem. offer_notified = false znaci da
// nijedan kanal nije dostavio poruku (osoblje treba pozvati klijenta); declined_offers pamti
// pocetke termina koje je klijent odbio, da mu se isti termin ne nudi ponovo. Status ostaje u postojecem
// toku waiting -> offered -> booked/expired/cancelled.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE waitlist_entries ADD COLUMN offered_slot tstzrange');
        DB::statement('ALTER TABLE waitlist_entries ADD COLUMN offered_provider_id uuid REFERENCES providers(id)');
        DB::statement('ALTER TABLE waitlist_entries ADD COLUMN offered_at timestamptz');
        DB::statement('ALTER TABLE waitlist_entries ADD COLUMN offer_expires_at timestamptz');
        DB::statement('ALTER TABLE waitlist_entries ADD COLUMN offer_notified boolean NOT NULL DEFAULT false');
        DB::statement("ALTER TABLE waitlist_entries ADD COLUMN declined_offers jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(declined_offers) = 'array')");
        DB::statement("CREATE INDEX waitlist_entries_offer_expiry_idx ON waitlist_entries (offer_expires_at) WHERE status = 'offered'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX waitlist_entries_offer_expiry_idx');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN declined_offers');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN offer_notified');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN offer_expires_at');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN offered_at');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN offered_provider_id');
        DB::statement('ALTER TABLE waitlist_entries DROP COLUMN offered_slot');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Depozit za grupne termine (ADR T-0001 korak 4): depozit je po POLAZNIKU, ne po terminu-sesiji.
// - appointment_attendees.status dobija `pending_deposit` (mjesto je drzano, racuna se u popunjenost, ali bez podsjetnika
//   dok depozit nije placen);
// - appointment_deposits.attendee_id veze depozit za polaznika; UNIQUE(appointment_id) vazi samo za individualne termine
//   (attendee_id IS NULL), a za polaznika vazi UNIQUE(attendee_id).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE appointment_attendees DROP CONSTRAINT IF EXISTS appointment_attendees_status_check');
        DB::statement("ALTER TABLE appointment_attendees ADD CONSTRAINT appointment_attendees_status_check CHECK (status IN ('booked', 'pending_deposit', 'cancelled', 'attended', 'no_show'))");

        DB::statement('ALTER TABLE appointment_deposits ADD COLUMN attendee_id uuid REFERENCES appointment_attendees(id)');
        DB::statement('ALTER TABLE appointment_deposits DROP CONSTRAINT IF EXISTS appointment_deposits_appointment_id_key');
        DB::statement('CREATE UNIQUE INDEX appointment_deposits_appointment_idx ON appointment_deposits (appointment_id) WHERE attendee_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX appointment_deposits_attendee_idx ON appointment_deposits (attendee_id) WHERE attendee_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS appointment_deposits_attendee_idx');
        DB::statement('DROP INDEX IF EXISTS appointment_deposits_appointment_idx');
        DB::statement('DELETE FROM appointment_deposits WHERE attendee_id IS NOT NULL');
        DB::statement('ALTER TABLE appointment_deposits DROP COLUMN IF EXISTS attendee_id');
        DB::statement('ALTER TABLE appointment_deposits ADD CONSTRAINT appointment_deposits_appointment_id_key UNIQUE (appointment_id)');
        DB::statement("UPDATE appointment_attendees SET status = 'cancelled' WHERE status = 'pending_deposit'");
        DB::statement('ALTER TABLE appointment_attendees DROP CONSTRAINT IF EXISTS appointment_attendees_status_check');
        DB::statement("ALTER TABLE appointment_attendees ADD CONSTRAINT appointment_attendees_status_check CHECK (status IN ('booked', 'cancelled', 'attended', 'no_show'))");
    }
};

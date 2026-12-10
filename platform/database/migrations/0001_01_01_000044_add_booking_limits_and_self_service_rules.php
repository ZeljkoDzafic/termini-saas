<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcije 03 (locations), 02 (provider_engagements) i 06 (services, appointments).
//
// Limiti i pravila rezervacije (paritet sa Fresha/Booksy/SimplyBook.me/Acuity). Sve kolone su
// opcione ili imaju default koji cuva dosadasnje ponasanje; NULL u limitu znaci "bez limita".
//   - max_bookings_per_day na lokaciji / usluzi / angazmanu pruzaoca: najvise toliko aktivnih
//     (ne-otkazanih) termina po lokalnom danu lokacije. Primjenjuje se na javne kanale; osoblje
//     u panelu moze upisati termin mimo limita (telefonski dogovor), kao i kod ostalih pravila;
//   - services.min_notice_minutes / max_advance_days: prepisuju pravilo lokacije za tu uslugu;
//   - buffer prije/poslije termina vec postoji (services.buffer_before_min/buffer_after_min);
//   - patient_self_*: klijent moze sam otkazati/pomjeriti termin potpisanim linkom iz poruke,
//     do `patient_*_notice_hours` prije pocetka; `patient_max_reschedules` ogranicava broj
//     pomjeranja (appointments.reschedule_count).
// Provjera limita je u aplikaciji (BookingLimitGuard, pod advisory lock-om po lokaciji i danu);
// DB CHECK-ovi osiguravaju samo opsege vrijednosti.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE locations ADD COLUMN max_bookings_per_day smallint');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000)');
        DB::statement('ALTER TABLE locations ADD COLUMN patient_self_cancel boolean NOT NULL DEFAULT true');
        DB::statement('ALTER TABLE locations ADD COLUMN patient_self_reschedule boolean NOT NULL DEFAULT true');
        DB::statement('ALTER TABLE locations ADD COLUMN patient_reschedule_notice_hours integer NOT NULL DEFAULT 24');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_patient_reschedule_notice_hours_check CHECK (patient_reschedule_notice_hours BETWEEN 0 AND 720)');
        DB::statement('ALTER TABLE locations ADD COLUMN patient_max_reschedules smallint NOT NULL DEFAULT 2');
        DB::statement('ALTER TABLE locations ADD CONSTRAINT locations_patient_max_reschedules_check CHECK (patient_max_reschedules BETWEEN 0 AND 20)');

        DB::statement('ALTER TABLE services ADD COLUMN max_bookings_per_day smallint');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000)');
        DB::statement('ALTER TABLE services ADD COLUMN min_notice_minutes integer');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_min_notice_minutes_check CHECK (min_notice_minutes IS NULL OR min_notice_minutes BETWEEN 0 AND 10080)');
        DB::statement('ALTER TABLE services ADD COLUMN max_advance_days integer');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_max_advance_days_check CHECK (max_advance_days IS NULL OR max_advance_days BETWEEN 1 AND 730)');

        DB::statement('ALTER TABLE provider_engagements ADD COLUMN max_bookings_per_day smallint');
        DB::statement('ALTER TABLE provider_engagements ADD CONSTRAINT provider_engagements_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000)');

        DB::statement('ALTER TABLE appointments ADD COLUMN reschedule_count smallint NOT NULL DEFAULT 0');
        // Brojanje po lokalnom danu ide kroz lower(slot) u rasponu dana: GiST nad slot postoji, ovaj
        // parcijalni indeks pokriva upit limita (lokacija + pocetak, bez otkazanih).
        DB::statement("CREATE INDEX appointments_limit_count_idx ON appointments (location_id, (lower(slot))) WHERE status <> 'cancelled'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX appointments_limit_count_idx');
        DB::statement('ALTER TABLE appointments DROP COLUMN reschedule_count');
        DB::statement('ALTER TABLE provider_engagements DROP COLUMN max_bookings_per_day');
        DB::statement('ALTER TABLE services DROP COLUMN max_advance_days');
        DB::statement('ALTER TABLE services DROP COLUMN min_notice_minutes');
        DB::statement('ALTER TABLE services DROP COLUMN max_bookings_per_day');
        DB::statement('ALTER TABLE locations DROP COLUMN patient_max_reschedules');
        DB::statement('ALTER TABLE locations DROP COLUMN patient_reschedule_notice_hours');
        DB::statement('ALTER TABLE locations DROP COLUMN patient_self_reschedule');
        DB::statement('ALTER TABLE locations DROP COLUMN patient_self_cancel');
        DB::statement('ALTER TABLE locations DROP COLUMN max_bookings_per_day');
    }
};

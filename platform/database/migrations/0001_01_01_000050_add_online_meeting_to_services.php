<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 06 (services).
//
// Online usluge (konsultacije, terapija na daljinu): usluga ima video-sastanak koji se salje klijentu
// u potvrdi termina (email, podsjetnik, .ics, stranica termina).
//   - online_meeting_provider: zoom | meet | jitsi | teams | other;
//   - online_meeting_url: stalna soba usluge/osoblja (https). Za `jitsi` bez URL-a se za svaki termin
//     generise jedinstvena soba (MeetingLinkResolver; sobu ne moze pogoditi neko ko nema link).
// Validaciju hosta po provajderu radi aplikacija (MeetingUrlValidator); baza garantuje https.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE services ADD COLUMN online_meeting_provider text CHECK (online_meeting_provider IS NULL OR online_meeting_provider IN ('zoom', 'meet', 'jitsi', 'teams', 'other'))");
        DB::statement("ALTER TABLE services ADD COLUMN online_meeting_url text CHECK (online_meeting_url IS NULL OR (online_meeting_url ~ '^https://' AND char_length(online_meeting_url) <= 500))");
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_online_meeting_consistency_check CHECK (online_meeting_url IS NULL OR online_meeting_provider IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE services DROP CONSTRAINT services_online_meeting_consistency_check');
        DB::statement('ALTER TABLE services DROP COLUMN online_meeting_url');
        DB::statement('ALTER TABLE services DROP COLUMN online_meeting_provider');
    }
};

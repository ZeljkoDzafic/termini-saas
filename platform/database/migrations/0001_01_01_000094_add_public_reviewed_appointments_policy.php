<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 13 (nastavak 000090).
//
// NALAZ (provjera pod ne-privilegovanom ulogom): javni imenik i profil cita objavljene recenzije i VEZE ih sa
// `appointments` (location_id, provider_id) bez tenant konteksta. `reviews` ima siroku SELECT politiku za objavljene
// (000053), ali `appointments` je samo pod `tenant_isolation`, pa je prosjek ocjena i lista recenzija u imeniku pod
// produkcijskom ulogom bila prazna (lokalno/CI rola je superuser pa se nije vidjelo).
//
// Politika dozvoljava SELECT samo termina na koje se odnosi OBJAVLJENA recenzija (javni podatak po dizajnu); svi ostali
// termini ostaju tenant-scoped. Aplikacija iz tih redova cita samo location_id/provider_id; politika ne moze suziti kolone,
// pa je ovo svjesna cijena uskog izlaganja (nepotvrdjeno pregledom sigurnosti).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE POLICY public_reviewed_read ON appointments FOR SELECT
              USING (EXISTS (SELECT 1 FROM reviews rv WHERE rv.appointment_id = appointments.id AND rv.status = 'published'))
        ");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS public_reviewed_read ON appointments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Izvjestaji o dostavi (delivery receipts).
//
// Do sada je `notification_log.status='sent'` znacilo samo "provajder je PRIMIO zahtjev" — ne i
// da je pacijent poruku dobio. Ta razlika je operativno bitna: SMS na ugasen telefon, Telegram
// blokiran bot, WhatsApp broj koji vise ne postoji — sve to danas izgleda kao uspjeh, pa
// ordinacija misli da je pacijent obavijesten a nije.
//
// Dvije izmjene:
//  1. `delivered_at` — vrijeme kad je provajder POTVRDIO isporuku. NULL na `sent` redu znaci
//     "poslato, potvrda nije stigla", sto je razlicito od neuspjeha.
//  2. Indeks na `provider_message_id` — webhook provajdera nosi ISKLJUCIVO taj identifikator, pa
//     bi bez indeksa svaki izvjestaj radio sekvencijalno citanje cijele tabele (a izvjestaja ima
//     tacno onoliko koliko i poslatih poruka). Djelimican indeks (WHERE NOT NULL) jer redovi u
//     statusu `queued`/`failed` nemaju taj identifikator i samo bi napuhali indeks.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_log', function (Blueprint $table): void {
            $table->timestampTz('delivered_at')->nullable();
        });

        DB::statement('CREATE INDEX notification_log_provider_message_id_idx
            ON notification_log (provider_message_id) WHERE provider_message_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS notification_log_provider_message_id_idx');

        Schema::table('notification_log', function (Blueprint $table): void {
            $table->dropColumn('delivered_at');
        });
    }
};

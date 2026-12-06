<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 02 (users.locale).
//
// Osnovni jezik platforme je srpski, latinica (proizvodna odluka, 2026-08-15). Ista vrijednost
// mora stajati na TRI mjesta, inace "osnovni jezik" zavisi od toga ko pita:
//   1. config('app.locale')                      — Laravelov default za sve sto nije zahtjev;
//   2. SetUiLocale::FALLBACK_LOCALE              — gost bez naloga, sesije i Accept-Language;
//   3. DEFAULT kolone `users.locale`             — OVA migracija, za svaki novokreiran nalog.
//
// Bez treceg bi se novoregistrovani korisnik zatekao na bosanskom iako je cijeli sajt na
// srpskom — `users.locale` ima prednost nad svime u SetUiLocale, pa bi ga DB default tiho
// prebacio natrag pri prvoj prijavi.
//
// POSTOJECI redovi se NE diraju: 'bs' u bazi je necija izricita preferenca (ili default iz
// vremena kad je bs bio osnovni), a migracija koja bi ih prepisala promijenila bi ljudima jezik
// bez pitanja. Default vrijedi samo za ono sto tek nastaje.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN locale SET DEFAULT 'sr'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN locale SET DEFAULT 'bs'");
    }
};

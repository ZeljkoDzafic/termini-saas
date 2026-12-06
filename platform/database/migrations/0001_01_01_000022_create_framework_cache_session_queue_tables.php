<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 14 "Framework tabele (cache, sesije, red poslova)".
//
// ZASTO POSTOJI (2026-08-14):
//
// Produkcijska konfiguracija ovog stacka je Redis (`config/cache.php`, `config/session.php` i
// `config/queue.php` imaju `redis` kao default), pa ove tabele ranije nisu ni postojale — Laravel
// ih nikad ne dodiruje dok su driveri `redis`.
//
// Problem je sto Laravelov VLASTITI default za te varijable NIJE redis nego `database`, pa svaki
// `.env` prepisan iz generickog Laravel sablona (ili Coolify env editor popunjen po navici) tiho
// prebaci aplikaciju na driver za koji ne postoji nijedna tabela. Izmjereno na produkcijskoj
// slici: sa `CACHE_STORE=database` javni `/up` vraca **HTTP 500**, healthcheck pada, kontejner
// je `unhealthy` i deploy stane — a boot log pritom pokazuje potpun uspjeh, jer se greska desava
// tek pri prvom zahtjevu. Sa `redis` isti kontejner vraca 200.
//
// Tabele su ovdje da taj scenario bude DEGRADACIJA (sporije, ali radi) umjesto POTPUNOG ISPADA.
// Preporuceni driver ostaje `redis` — `deploy:check` i dalje javlja FAIL ako nije.
//
// Definicije prate Laravelove standardne migracije, sa jednom OBAVEZNOM izmjenom:
// `sessions.user_id` je **uuid**, ne `foreignId` (bigint). `users.id` je u ovom repou uuid, pa bi
// stock migracija napravila kolonu u koju se korisnik ne moze upisati. Isti razlog zbog kojeg
// migracija 0001_01_01_000020 koristi `uuidMorphs` umjesto Sanctumovog `morphs` (ADR-0017).
//
// Namjerno BEZ foreign key-a na `users`: sesija mora prezivjeti brisanje korisnika (ON DELETE
// CASCADE bi tiho odjavio administratora usred rada), a Laravel tu koloru koristi samo kao indeks
// za `AuthenticateSession`/"logout other devices", nikad kao referencijalni integritet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            // uuid, NE foreignId — vidi komentar iznad.
            $table->uuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
    }
};

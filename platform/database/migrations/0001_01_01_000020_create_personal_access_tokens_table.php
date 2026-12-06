<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sanctum tokeni za pacijentskog mobilnog klijenta (ADR-0017).
//
// ZASTO VLASTITA MIGRACIJA umjesto Sanctumove: njegova standardna migracija koristi
// `$table->morphs('tokenable')`, sto daje `tokenable_id` kao **bigint** — a `users.id` je u ovom
// repou **uuid**. Sa Sanctumovom migracijom token se ne bi mogao vezati za korisnika. Zato ovdje
// `uuidMorphs`, a Sanctumovo automatsko ucitavanje migracija je iskljuceno u AppServiceProvider
// (`Sanctum::ignoreMigrations()`) da ne dodje do duple tabele.
//
// Migracije su izvor istine (ADR-0013), pa `db/schema.sql` nosi istu definiciju i CI job
// `database` poredi oba.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            // Rok je OBAVEZAN u praksi (PatientApiTokenService uvijek postavlja `expires_at`);
            // kolona je nullable samo zato sto Sanctum tako ocekuje.
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};

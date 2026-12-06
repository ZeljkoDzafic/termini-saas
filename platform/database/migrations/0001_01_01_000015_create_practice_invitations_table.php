<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 07 "Dijeljenje i saglasnost" (T402): practice_relationships (migracija
// 0001_01_01_000007) nema token/expiry kolone potrebne za invitation workflow — ova tabela
// dodaje ih odvojeno umjesto da se practice_relationships prosiruje, jer poziv (jednokratan,
// vremenski ogranicen artefakt) i odnos (trajno stanje "ordinacija <-> pacijent") imaju razlicit
// zivotni ciklus. token_hash cuva HMAC iz App\Domain\Clinical\Shared\EncryptedBinary::deterministicHash()
// — sirovi token se NIKAD ne persistuje (AGENTS.md "logovi ne smiju sadrzavati... token").
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('organization_id')->references('id')->on('organizations');
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('token_hash');
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_invitations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Opt-in tok za messaging kanale (dovrsava integracioni talas 2026-08-03): migracija 000016 je
// uvela `patient_channel_identities`, ali NIJE postojao nijedan ulazni tok koji te redove stvara —
// Telegram chat_id nastaje tek kad pacijent posalje /start botu, Viber subscriber ID tek kad
// pacijent otvori razgovor sa business nalogom. Ova migracija nosi dvije izmjene:
//
//  1. `channel_opt_in_tokens`: jednokratni, vremenski ograniceni token koji ordinacija/portal daju
//     pacijentu kao deep-link (t.me/<bot>?start=<token>, viber://pa?chatURI=...&context=<token>).
//     Webhook (App\Http\Controllers\Webhooks\*) token zamijeni za vezu pacijent<->kanal-identifikator.
//     Cuva se ISKLJUCIVO deterministicki hash tokena (EncryptedBinary::deterministicHash), nikad
//     plaintext — procureni red iz baze ne smije biti dovoljan da neko tudji nalog veze na svoj
//     Telegram. `channel` NULL znaci "bilo koji messaging kanal" (isti link radi za Telegram i Viber).
//
//  2. `patient_channel_identities.identifier_hash`: deterministicki HMAC identifikatora (isti
//     mehanizam kao `patient_identities.national_id_hash`). Bez njega se red ne moze NACI po
//     identifikatoru — `identifier_enc` je nedeterministicki sifrat — a Viber `unsubscribed`
//     webhook nosi SAMO subscriber ID (pacijent povlaci opt-in sa svoje strane) i taj event se
//     mora moci sprovesti bez table-scana i dekriptovanja svih redova.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_opt_in_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('token_hash')->unique();
            $table->text('channel')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        // Isti skup vrijednosti kao patient_channel_identities_channel_check — email i push nisu
        // messaging identifikatori pa nemaju sta traziti ni ovdje.
        DB::statement("ALTER TABLE channel_opt_in_tokens ADD CONSTRAINT channel_opt_in_tokens_channel_check
            CHECK (channel IS NULL OR channel IN ('sms','whatsapp','viber','telegram'))");

        Schema::table('patient_channel_identities', function (Blueprint $table): void {
            $table->text('identifier_hash')->nullable();
            $table->index(['channel', 'identifier_hash'], 'patient_channel_identities_channel_identifier_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::table('patient_channel_identities', function (Blueprint $table): void {
            $table->dropIndex('patient_channel_identities_channel_identifier_hash_idx');
            $table->dropColumn('identifier_hash');
        });

        Schema::dropIfExists('channel_opt_in_tokens');
    }
};

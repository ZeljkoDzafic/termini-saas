<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Jedna migracija za integracioni talas (produktna odluka 2026-08-03): stvarni provajderi
// umjesto samih Null adaptera — messaging kanali, online placanje, regionalna fiskalizacija —
// plus geo sifarnik drzava/gradova bivse Jugoslavije.
//
// Pet grupa izmjena, sve u istoj migraciji jer su dio iste produktne odluke i CI schema drift
// provjera (ADR-0013) poredi db/schema.sql kao cjelinu:
//
//  1. notification_log.channel: dodani 'viber' i 'telegram'. Regionalna stvarnost je da messaging
//     aplikacije imaju vecu penetraciju od SMS-a i drasticno su jeftinije (SMS je fallback, ne
//     primarni kanal) — CHECK bez njih bi tiho obarao upis podsjetnika na tim kanalima.
//  2. payments.method: dodan 'wallet'. Monri je karticni gateway ('card'), ali Skrill je digitalni
//     novcanik — 'card' bi bio netacna klasifikacija u finansijskom izvjestaju.
//  3. invoices fiskalne kolone: dosad je FiscalReceiptReference bio VRACAN ali nigdje cuvan
//     (vidi komentar u InvoiceService::markPaid) — placena a nefiskalizovana faktura se nije
//     mogla razlikovati od fiskalizovane nakon restarta. jurisdiction je nullable jer se puni
//     tek pri fiskalizaciji, a fiscal_payload cuva odgovor provajdera (JSON) za reklamacije.
//  4. subdivision_code na organizations i locations: fiskalna jurisdikcija u BiH nije drzavna
//     nego entitetska (FBiH i RS imaju odvojene sisteme), pa country_code nije dovoljan. Ista
//     kolona rjesava i rupu prijavljenu u T1007 — PublicHolidayResolver zna razlikovati
//     entitetske praznike, ali lokacija dosad nije imala nacin da kaze kojem entitetu pripada.
//  5. countries/cities sifarnik: normalizovana lista za filtere i registraciju. NAMJERNO bez FK
//     sa locations.city/country_code — sifarnik je pomoc pri unosu i osnova za filter/geo
//     autocomplete, nikad ogranicenje: bilo koji grad i bilo koja drzava moraju ostati unosivi
//     (produktni zahtjev), pa slobodan tekst na locations ostaje izvor istine za tu lokaciju.
return new class extends Migration
{
    public function up(): void
    {
        // 1. Messaging kanali.
        DB::statement('ALTER TABLE notification_log DROP CONSTRAINT IF EXISTS notification_log_channel_check');
        DB::statement("ALTER TABLE notification_log ADD CONSTRAINT notification_log_channel_check
            CHECK (channel IN ('sms','email','whatsapp','viber','telegram','push'))");

        // 1b. Identifikatori pacijenta po kanalu. BEZ ove tabele messaging kaskada radi samo
        // djelimicno: telefon iz patient_identities.contact_enc pokriva viber/whatsapp/sms,
        // ali Telegram koristi chat_id koji NIJE telefon i ne moze se izvesti (bot ne moze
        // inicirati razgovor — pacijent mora prvi poslati /start).
        //
        // identifier_enc je sifrovan istim mehanizmom kao contact_enc (App\Domain\Clinical\Shared\
        // EncryptedBinary) — identifikator kanala je licni podatak, ne tehnicki kljuc.
        // opt_in_at je pravni artefakt, ne UX detalj: slanje na messaging kanal bez dokazanog
        // opt-ina je problem i po GDPR-u i po ToS-u samih platformi (posebno WhatsApp).
        Schema::create('patient_channel_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('patient_identity_id')->references('id')->on('patient_identities');
            $table->text('channel');
            $table->binary('identifier_enc');
            $table->timestampTz('opt_in_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['patient_identity_id', 'channel']);
        });

        DB::statement("ALTER TABLE patient_channel_identities ADD CONSTRAINT patient_channel_identities_channel_check
            CHECK (channel IN ('sms','whatsapp','viber','telegram'))");

        // 2. Digitalni novcanik kao zaseban metod placanja.
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check
            CHECK (method IN ('card','cash','bank_transfer','insurance','wallet'))");

        // 3. Fiskalni trag na fakturi.
        Schema::table('invoices', function (Blueprint $table): void {
            $table->text('fiscal_receipt_number')->nullable()->after('issued_at');
            $table->text('fiscal_jurisdiction')->nullable()->after('fiscal_receipt_number');
            $table->timestampTz('fiscalized_at')->nullable()->after('fiscal_jurisdiction');
            $table->jsonb('fiscal_payload')->nullable()->after('fiscalized_at');
        });

        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_fiscal_jurisdiction_check
            CHECK (fiscal_jurisdiction IS NULL OR fiscal_jurisdiction IN ('ba-fbih','ba-srp','rs','mk'))");

        // Fiskalni broj je jedinstven unutar jurisdikcije — duplikat znaci dvostruko prijavljen
        // promet, sto je poreski prekrsaj, ne samo aplikativna greska.
        DB::statement('CREATE UNIQUE INDEX idx_invoices_fiscal_receipt
            ON invoices (fiscal_jurisdiction, fiscal_receipt_number)
            WHERE fiscal_receipt_number IS NOT NULL');

        // 4. Entitetska/regionalna podjela (fiskalna jurisdikcija + praznici).
        Schema::table('organizations', function (Blueprint $table): void {
            $table->string('subdivision_code', 10)->nullable()->after('country_code');
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->string('subdivision_code', 10)->nullable()->after('country_code');
        });

        // 5. Geo sifarnik.
        Schema::create('countries', function (Blueprint $table): void {
            $table->char('code', 2)->primary();
            $table->text('name');
            $table->jsonb('name_localized')->default(DB::raw("'{}'::jsonb"));
            $table->text('calling_code')->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->text('default_timezone')->nullable();
            // Fokus trziste (bivsa Jugoslavija) se u UI-u nudi prvo, ali ostale drzave ostaju
            // unosive — ovo je redoslijed prikaza, ne dozvola.
            $table->boolean('primary_market')->default(false);
            $table->boolean('active')->default(true);
        });

        Schema::create('cities', function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->char('country_code', 2);
            $table->string('subdivision_code', 10)->nullable();
            $table->text('name');
            // Latinicni oblik bez dijakritike — pretraga "Banja Luka" mora naci i "Бања Лука" i
            // "Banja Luka" (isti problem koji App\Domain\Directory\Languages\Transliterator vec
            // rjesava za korisnicki unos, ovdje je predracunato radi indeksa).
            $table->text('name_ascii');
            $table->jsonb('name_localized')->default(DB::raw("'{}'::jsonb"));
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->integer('population')->nullable();
            $table->boolean('active')->default(true);

            $table->foreign('country_code')->references('code')->on('countries');
            $table->unique(['country_code', 'name']);
            $table->index(['country_code', 'name_ascii']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_channel_identities');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('countries');

        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('subdivision_code');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('subdivision_code');
        });

        DB::statement('DROP INDEX IF EXISTS idx_invoices_fiscal_receipt');
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_fiscal_jurisdiction_check');

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn(['fiscal_receipt_number', 'fiscal_jurisdiction', 'fiscalized_at', 'fiscal_payload']);
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check
            CHECK (method IN ('card','cash','bank_transfer','insurance'))");

        DB::statement('ALTER TABLE notification_log DROP CONSTRAINT IF EXISTS notification_log_channel_check');
        DB::statement("ALTER TABLE notification_log ADD CONSTRAINT notification_log_channel_check
            CHECK (channel IN ('sms','email','whatsapp','push'))");
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Dvije rupe prijavljene tokom integracionog talasa (2026-08-07), obje blokiraju stvaran rad van
// BiH odnosno stvaran novcani promet:
//
//  1. VALUTA JE BILA HARDKODOVANA. `invoices`/`payments`/`price_items` imaju DEFAULT 'BAM', a
//     InvoiceService::issue() je tu vrijednost i upisivao. Za organizaciju u Srbiji ili Makedoniji
//     fiskalni racun MORA biti u RSD odnosno MKD — SerbiaFiscalizationAdapter to ne moze ispraviti
//     jer adapteri namjerno ne diraju iznose. `organizations.default_currency` daje izvor istine po
//     tenantu; kolone na dokumentima ostaju (racun se ne mijenja retroaktivno kad organizacija
//     promijeni valutu).
//
//  2. `payments.provider_reference` NIJE IMAO UNIQUE INDEKS. To je referenca koju MI izdajemo i
//     saljemo platnom provajderu, pa je po njoj callback pronalazi red. Dva reda sa istom
//     referencom znace da callback ne moze znati koji je "pravi" — OnlinePaymentService to
//     detektuje (`limit(2)` -> AmbiguousReference) umjesto da naslijepo naplati prvi, ali detekcija
//     u kodu nije isto sto i nemogucnost u bazi. Parcijalan indeks jer je NULL legitiman (gotovina
//     i bankovni transfer nemaju referencu provajdera).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->char('default_currency', 3)->default('BAM')->after('subdivision_code');
        });

        // ISO 4217 alfa-3, velika slova. CHECK je namjerno oblik a ne lista valuta: sifarnik valuta
        // se mijenja cesce od seme, a `countries.currency_code` vec nosi stvarnu listu za UI.
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_default_currency_check
            CHECK (default_currency ~ '^[A-Z]{3}$')");

        DB::statement('CREATE UNIQUE INDEX idx_payments_provider_reference
            ON payments (provider_reference)
            WHERE provider_reference IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_payments_provider_reference');
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_default_currency_check');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('default_currency');
        });
    }
};

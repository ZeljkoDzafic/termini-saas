<?php

declare(strict_types=1);

/**
 * Online plaćanje — Monri kao podrazumijevani (kartični), Skrill kao rezervni (digitalni novčanik).
 *
 * Sve tajne dolaze ISKLJUČIVO iz env() i nikad iz repoa (AGENTS.md "`.env` — nikad ne commituj").
 * Nijedna vrijednost odavde se ne loguje: `merchant_key` i `secret_word` su tajne kojima se
 * verifikuju potpisi callbackova, pa bi njihovo pojavljivanje u logu bilo isto što i objavljivanje
 * mogućnosti da bilo ko naplati bilo koju fakturu (AGENTS.md pravilo 7).
 *
 * Podrazumijevano su OBA provajdera ISKLJUČENA (`enabled` => false). Nekonfigurisano okruženje tako
 * dobija App\Domain\Billing\Gateway\NullPaymentGateway, koji nikad ne pravi vanjski poziv — isti
 * fail-safe obrazac kao NullFiscalizationAdapter i NullGeocoder.
 */
return [

    /*
     * Podrazumijevani provajder i rezervni koji ga zamjenjuje kad je isključen ili bez kredencijala.
     * Odluka je KONFIGURACIONA — App\Domain\Billing\Gateway\GatewaySelector ne zna nijedno ime
     * unaprijed, pa se prebacivanje na rezervnog radi promjenom env-a, ne izmjenom koda.
     */
    'default' => env('PAYMENTS_DEFAULT_GATEWAY', 'monri'),
    'fallback' => env('PAYMENTS_FALLBACK_GATEWAY', 'skrill'),

    /*
     * Naziv koji platilac vidi na hostovanoj stranici provajdera (Monri `order_info`, Skrill
     * `recipient_description`). Nikad ne smije sadržavati naziv usluge, dijagnozu ni bilo šta
     * kliničko — samo brend i referenca plaćanja (Ustav §7).
     */
    /*
     * Javna stranica uplate depozita (`/depozit/{organizacija}/{termin}`, potpisan link). Iskljucena
     * dok se eksplicitno ne ukljuci; i kad je ukljucena, uplata se nudi samo uz upotrebljiv provajder.
     */
    'deposit_page_enabled' => (bool) env('PAYMENTS_DEPOSIT_PAGE_ENABLED', false),

    /*
     * Povrat uplate kroz provajdera (App\Domain\Billing\Refunds). Prazno = iskljuceno: povrat depozita
     * ostaje `refund_pending` i biznis ga vraca rucno. Vrijednosti: `monri`, `skrill`, `fake` (samo van
     * produkcije). Adapteri za Monri i Skrill cekaju potvrdu API dokumentacije (vidi klase).
     */
    'refunds' => [
        'driver' => env('PAYMENTS_REFUND_DRIVER'),
    ],

    'brand_name' => env('PAYMENTS_BRAND_NAME', 'NađiTermin'),

    'urls' => [

        /*
         * Gdje provajder vraća pacijentov browser. Ovo su STRANICE za korisnika i nikad se ne
         * koriste kao dokaz plaćanja — jedini izvor istine o naplati je potpisan callback.
         */
        'success' => env('PAYMENTS_SUCCESS_URL'),
        'cancel' => env('PAYMENTS_CANCEL_URL'),

        /*
         * Bazna adresa callback (webhook) rute. GatewaySelector dodaje ime provajdera kao zadnji
         * segment, npr. `https://app.example/webhooks/payments/monri` — isti oblik kao ruta koja ga
         * prima, da kontroler zna kojim potpisom verifikuje zahtjev.
         *
         * MORA biti javno dostupan HTTPS URL. Bez njega GatewaySelector smatra provajdera
         * nekonfigurisanim: plaćanje koje se može započeti ali nikad potvrditi je gore od
         * nedostupnog provajdera (pacijent plati, faktura ostane neplaćena).
         */
        'callback_base' => env('PAYMENTS_CALLBACK_BASE_URL'),
    ],

    'gateways' => [

        /*
         * Monri WebPay v2 form (redirect) integracija — kartični podaci nikad ne prolaze kroz našu
         * aplikaciju (PCI DSS SAQ A, vidi App\Domain\Billing\Gateway\MonriGateway).
         */
        'monri' => [
            'enabled' => (bool) env('MONRI_ENABLED', false),

            /*
             * `authenticity_token` identifikuje trgovca i ide u formu (nije tajna u kriptografskom
             * smislu). `merchant_key` je TAJNA kojom se računa digest zahtjeva i verifikuje digest
             * callbacka — bez nje se ni jedno ni drugo ne može ni izračunati ni provjeriti.
             */
            'authenticity_token' => env('MONRI_AUTHENTICITY_TOKEN'),
            'merchant_key' => env('MONRI_MERCHANT_KEY'),

            /*
             * Default je TEST forma, ne produkciona: pogrešno/nedovršeno konfigurisano okruženje tako
             * nikad ne pošalje stvarnu transakciju na produkcioni acquirer. Produkcija eksplicitno
             * postavlja `https://ipg.monri.com/v2/form`.
             */
            'form_url' => env('MONRI_FORM_URL', 'https://ipgtest.monri.com/v2/form'),

            'language' => env('MONRI_LANGUAGE', 'bs'),

            /*
             * `purchase` = odmah naplati. `authorize` bi samo rezervisao sredstva i zahtijevao
             * kasniju capture operaciju, koja u ovoj integraciji NIJE implementirana — ne mijenjati
             * na `authorize` prije nego capture postoji, jer bi plaćanja ostajala nenaplaćena.
             */
            'transaction_type' => env('MONRI_TRANSACTION_TYPE', 'purchase'),
        ],

        /*
         * Skrill Quick Checkout — rezervni provajder, mapira se na PaymentMethod::Wallet (ne Card).
         */
        'skrill' => [
            'enabled' => (bool) env('SKRILL_ENABLED', false),

            /*
             * Email trgovačkog Skrill naloga na koji se plaća, i numerički `merchant_id` koji ulazi u
             * `md5sig`. `secret_word` je TAJNA iz Skrill naloga i služi ISKLJUČIVO za verifikaciju
             * `status_url` (IPN) callbacka — nije isto što i API/MQI password za refundacije.
             */
            'pay_to_email' => env('SKRILL_PAY_TO_EMAIL'),
            'merchant_id' => env('SKRILL_MERCHANT_ID'),
            'secret_word' => env('SKRILL_SECRET_WORD'),

            'checkout_url' => env('SKRILL_CHECKOUT_URL', 'https://pay.skrill.com'),
            'language' => env('SKRILL_LANGUAGE', 'EN'),
        ],
    ],
];

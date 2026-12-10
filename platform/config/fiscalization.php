<?php

declare(strict_types=1);

/*
 * Regionalna fiskalizacija — konfiguracija po JURISDIKCIJI, ne po drzavi.
 *
 * Kljucevi su tacno vrijednosti App\Enums\FiscalJurisdiction / invoices.fiscal_jurisdiction CHECK
 * constraint-a ('ba-fbih','ba-srp','rs','mk'). U BiH postoje DVIJE jurisdikcije jer fiskalizacija
 * tamo nije drzavna nego entitetska (FBiH i RS imaju odvojene zakone, odvojene poreske uprave i
 * odvojenu opremu) — vidi App\Domain\Billing\Fiscalization\FiscalJurisdictionResolver.
 *
 * ====================================================================================
 * VAZNA NAPOMENA (isti ton i namjena kao napomena u config/triage.php):
 * ====================================================================================
 * Nazivi i semantika parametara ispod su INTEGRACIONI SKELET, izvedeni iz javno poznatog OBLIKA ovih
 * fiskalnih sistema — NISU provjereni protiv zvanicne dokumentacije ni protiv stvarnog uredjaja.
 * Prije produkcije, za SVAKU jurisdikciju, tacan protokol, tacna obavezna polja, tacne oznake
 * poreskih stopa i tacan postupak storniranja MORAJU biti potvrdjeni iz zvanicne dokumentacije te
 * poreske uprave I ovjereni kod ovlastenog servisera / integratora (za Srbiju: kroz sertifikaciju
 * ESIR-a kod Poreske uprave). Ne mijenjaj ove parametre pretpostavljajuci poresku validnost.
 *
 * `enabled` je svuda FALSE po defaultu i to je namjerno: dok jurisdikcija nije stvarno integrisana i
 * ovjerena, fiskalizacija za nju MORA pasti (fail-closed) umjesto da tiho "uspije" i ostavi placenu
 * fakturu bez prijavljenog prometa. Nema tihog no-op fallbacka.
 *
 * Za FBiH, RS i MK `endpoint` je LOKALNI fiskalni servis/uredjaj ili middleware ovlastenog
 * servisera na mrezi biznisa (offline, uredjaj-orijentisan model) — nikad javni drzavni endpoint.
 * Za Srbiju `endpoint` je L-PFR (lokalni) ili V-PFR (kod Poreske uprave), zavisno od `pfr_type`.
 *
 * POREZNE OZNAKE (`tax_label` / `vat_label`) I NAZIV GENERICKE STAVKE: njihove vrijednosti nisu
 * zakucane i ne smiju se izvoditi iz vrste djelatnosti; svaka jurisdikcija ih dobija iskljucivo iz
 * konfiguracije, a ispravnost MORA potvrditi ovlasteni serviser / poreska uprava prije ukljucenja.
 * Nijedna jurisdikcija nije ukljucena po defaultu.
 *
 * Tajne (PIN bezbjednosnog elementa, API kljucevi) idu kroz secrets manager i env, NIKAD u repo
 * (AGENTS.md "Gdje NE smijes pisati").
 */
return [

    'jurisdictions' => [

        /*
         * Federacija BiH — fiskalni uredjaji/printeri, Zakon o fiskalnim sistemima FBiH.
         * Vidi App\Domain\Billing\Fiscalization\FbihFiscalizationAdapter za listu otvorenih pitanja
         * za ovlastenog servisera.
         */
        'ba-fbih' => [
            'enabled' => (bool) env('FISCALIZATION_BA_FBIH_ENABLED', false),
            'endpoint' => env('FISCALIZATION_BA_FBIH_ENDPOINT'),
            'timeout_seconds' => (int) env('FISCALIZATION_BA_FBIH_TIMEOUT_SECONDS', 10),
            // Oznaka fiskalnog uredjaja/modula i PDV/ID broj obveznika — oba obavezna (fail-closed).
            'device_id' => env('FISCALIZATION_BA_FBIH_DEVICE_ID'),
            'tax_number' => env('FISCALIZATION_BA_FBIH_TAX_NUMBER'),
            // Oznaka poreske stope/oslobodjenja koja se salje na fiskalni racun. Vrijednost se bira
            // KONFIGURACIJOM, ne pretpostavkom o vrsti djelatnosti; tacnu oznaku MORA potvrditi
            // ovlasteni serviser / poreska uprava. Bez default vrijednosti (fail-closed).
            'tax_label' => env('FISCALIZATION_BA_FBIH_TAX_LABEL'),
            'operator_id' => env('FISCALIZATION_BA_FBIH_OPERATOR_ID'),
            'business_unit' => env('FISCALIZATION_BA_FBIH_BUSINESS_UNIT'),
            'api_key' => env('FISCALIZATION_BA_FBIH_API_KEY'),
        ],

        /*
         * Republika Srpska — odvojen sistem od FBiH (Poreska uprava RS), takodje uredjaj-orijentisan.
         * Vidi App\Domain\Billing\Fiscalization\RepublikaSrpskaFiscalizationAdapter.
         */
        'ba-srp' => [
            'enabled' => (bool) env('FISCALIZATION_BA_SRP_ENABLED', false),
            'endpoint' => env('FISCALIZATION_BA_SRP_ENDPOINT'),
            'timeout_seconds' => (int) env('FISCALIZATION_BA_SRP_TIMEOUT_SECONDS', 10),
            'device_id' => env('FISCALIZATION_BA_SRP_DEVICE_ID'),
            'tax_number' => env('FISCALIZATION_BA_SRP_TAX_NUMBER'),
            'tax_label' => env('FISCALIZATION_BA_SRP_TAX_LABEL'),
            'operator_id' => env('FISCALIZATION_BA_SRP_OPERATOR_ID'),
            'business_unit' => env('FISCALIZATION_BA_SRP_BUSINESS_UNIT'),
            'api_key' => env('FISCALIZATION_BA_SRP_API_KEY'),
        ],

        /*
         * Srbija — SUF (Sistem za upravljanje fiskalizacijom), ESIR -> PFR -> SUF. Jedina od cetiri
         * jurisdikcije sa stvarnim online modelom u realnom vremenu i sa verifikacionim QR/linkom.
         * Vidi App\Domain\Billing\Fiscalization\SerbiaFiscalizationAdapter za otvorena pitanja
         * (naziv bezbjednosnog header-a, verzija API-ja, oznake poreskih stopa, mapiranje metoda
         * placanja).
         */
        'rs' => [
            'enabled' => (bool) env('FISCALIZATION_RS_ENABLED', false),
            // L-PFR (lokalni, radi i bez interneta) ili V-PFR (kod Poreske uprave, trazi vezu u
            // realnom vremenu).
            'pfr_type' => env('FISCALIZATION_RS_PFR_TYPE', 'l-pfr'),
            'endpoint' => env('FISCALIZATION_RS_ENDPOINT'),
            'timeout_seconds' => (int) env('FISCALIZATION_RS_TIMEOUT_SECONDS', 15),
            // PIB obveznika.
            'tin' => env('FISCALIZATION_RS_TIN'),
            // TODO (nepotvrdjeno): tacan naziv bezbjednosnog header-a. U javnim izvorima se pominju
            // i 'PAC' i 'PAK'. Konfigurabilan je upravo zato da pogresna pretpostavka ne bude
            // zakucana u kodu — potvrditi iz tehnickog uputstva Poreske uprave Srbije.
            'security_header_name' => env('FISCALIZATION_RS_SECURITY_HEADER_NAME', 'PAC'),
            // PIN bezbjednosnog elementa (kartice). TAJNA — samo iz secrets managera.
            'secure_element_pin' => env('FISCALIZATION_RS_SECURE_ELEMENT_PIN'),
            // Oznaka poreske stope. KOJA oznaka se salje zavisi od djelatnosti i poreskog statusa
            // obveznika i bira se konfiguracijom; MORA je potvrditi ovlasteni serviser. Obavezno,
            // bez default vrijednosti (fail-closed).
            'vat_label' => env('FISCALIZATION_RS_VAT_LABEL'),
            // TODO: mapiranje App\Enums\PaymentMethod -> PFR paymentType NIJE implementirano;
            // trenutno se salje ova jedna vrijednost. Prijavljena rupa, vidi adapter.
            'payment_type' => env('FISCALIZATION_RS_PAYMENT_TYPE'),
            'invoice_type' => env('FISCALIZATION_RS_INVOICE_TYPE', 'Normal'),
            'transaction_type' => env('FISCALIZATION_RS_TRANSACTION_TYPE', 'Sale'),
            'cashier_id' => env('FISCALIZATION_RS_CASHIER_ID'),
            /*
             * Ustav §7: srbijanski model zahtijeva stavke na racunu, a naziv stavke cjenovnika u ovom
             * sistemu moze nositi opis koji otkriva osjetljive podatke o klijentu. Zato se salje JEDNA
             * genericka stavka sa ukupnim iznosom — ovaj naziv. Nikad naziv stavke cjenovnika, nikad
             * naziv usluge. Neutralan default ("Usluga"); biznis ga moze promijeniti env varijablom,
             * ali naziv i pripadajucu poresku oznaku mora potvrditi ovlasteni serviser.
             */
            'generic_item_name' => env('FISCALIZATION_RS_GENERIC_ITEM_NAME', 'Usluga'),
        ],

        /*
         * Sjeverna Makedonija — UJP (Uprava za javni prihodi), fiskalni uredjaji.
         * Vidi App\Domain\Billing\Fiscalization\NorthMacedoniaFiscalizationAdapter.
         */
        'mk' => [
            'enabled' => (bool) env('FISCALIZATION_MK_ENABLED', false),
            'endpoint' => env('FISCALIZATION_MK_ENDPOINT'),
            'timeout_seconds' => (int) env('FISCALIZATION_MK_TIMEOUT_SECONDS', 10),
            'device_id' => env('FISCALIZATION_MK_DEVICE_ID'),
            'tax_number' => env('FISCALIZATION_MK_TAX_NUMBER'),
            'tax_label' => env('FISCALIZATION_MK_TAX_LABEL'),
            'operator_id' => env('FISCALIZATION_MK_OPERATOR_ID'),
            'business_unit' => env('FISCALIZATION_MK_BUSINESS_UNIT'),
            'api_key' => env('FISCALIZATION_MK_API_KEY'),
        ],
    ],
];

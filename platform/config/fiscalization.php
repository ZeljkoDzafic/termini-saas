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
 * Za `rs` (Srbija) i `mk` nazivi i semantika parametara ispod su INTEGRACIONI SKELET, izvedeni iz
 * javno poznatog OBLIKA ovih sistema — NISU provjereni protiv zvanicne dokumentacije ni stvarnog
 * uredjaja. (`ba-srp` je dokumentovan prema OFS API-ju, vidi nize; nije testiran na uredjaju.)
 * Prije produkcije, za SVAKU jurisdikciju, tacan protokol, tacna obavezna polja, tacne oznake
 * poreskih stopa i tacan postupak storniranja MORAJU biti potvrdjeni iz zvanicne dokumentacije te
 * poreske uprave I ovjereni kod ovlastenog servisera / integratora (za Srbiju: kroz sertifikaciju
 * ESIR-a kod Poreske uprave). Ne mijenjaj ove parametre pretpostavljajuci poresku validnost.
 *
 * `enabled` je svuda FALSE po defaultu i to je namjerno: dok jurisdikcija nije stvarno integrisana i
 * ovjerena, fiskalizacija za nju MORA pasti (fail-closed) umjesto da tiho "uspije" i ostavi placenu
 * fakturu bez prijavljenog prometa. Nema tihog no-op fallbacka.
 *
 * Za MK `endpoint` je LOKALNI fiskalni servis/uredjaj ili middleware ovlastenog servisera na mrezi
 * biznisa — nikad javni drzavni endpoint. FBiH i RS vise NE koriste ovaj model: RS ide preko
 * OFS ESIR API-ja (`ba-srp` ispod), FBiH nema integraciju (fail-closed skelet).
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
         * Federacija BiH — FAIL-CLOSED SKELET. Nema javne tehnicke specifikacije ni sandboxa, pa
         * integracije nema: App\Support\Fiscal\Fbih\FbihFiscalAdapter baca "not available" i
         * nista ne izdaje, a ovdje nema parametara protokola. Organizacija u FBiH ostaje na rezimu
         * "external_device" (racun izdaje na svom odobrenom uredjaju, program vodi evidenciju).
         */
        'ba-fbih' => [
            'enabled' => false,
        ],

        /*
         * Republika Srpska — fiskalizacija ISKLJUCIVO preko OFS P5 EFU ESIR API-ja
         * (https://api.ofs.ba). RS ima centralni sistem Poreske uprave (SUF) i uredjaj izdaje
         * racun (ESIR + L-PFR + bezbjednosni element); model NIJE "uredjaj-orijentisan offline".
         * Vidi App\Support\Fiscal\Ofs\OfsRsFiscalAdapter i docs/FISCALIZATION-RS-OFS.md.
         *
         * `enabled` je PLATFORMSKI prekidac (kill switch), zadano FALSE: dok je false nista se ne
         * salje uredjaju, bez obzira na postavke organizacije. Postavke po organizaciji (mod
         * off/optional/required, transport, URL, sifrovan kljuc, serijski broj) su u tabeli
         * `fiscal_settings`, ne u env-u. Poreske oznake NISU ovdje: dolaze iskljucivo iz /api/status.
         */
        'ba-srp' => [
            'enabled' => (bool) env('FISCALIZATION_BA_SRP_ENABLED', false),
            'timeout_seconds' => (int) env('FISCALIZATION_BA_SRP_TIMEOUT_SECONDS', 15),
            // Bazni URL OFS Clouda NIJE u javnoj dokumentaciji (samo zaglavlje X-Teron-SerialNumber):
            // obavezno polje bez zadane vrijednosti. Koristi se samo ako organizacija nema vlastiti URL.
            'cloud_base_url' => env('FISCALIZATION_BA_SRP_CLOUD_BASE_URL'),
            // Probni racuni (invoiceType=Training) u produkciji su zabranjeni dok se ovo izricito ne ukljuci.
            'allow_training_in_production' => (bool) env('FISCALIZATION_BA_SRP_ALLOW_TRAINING_IN_PRODUCTION', false),
            // Neutralni naziv za racune bez stavki (nikad klinicki opis).
            'generic_item_name' => env('FISCALIZATION_BA_SRP_GENERIC_ITEM_NAME', 'Usluga'),
            'outbox' => [
                // Najvise stvarnih POST pokusaja prije statusa `failed` (prolazne 5xx greske).
                'max_post_attempts' => (int) env('FISCALIZATION_BA_SRP_MAX_POST_ATTEMPTS', 8),
                // Backoff u sekundama po broju pokusaja (zadnja vrijednost vazi za sve dalje).
                'backoff_seconds' => [15, 60, 300, 900, 3600],
                // OFS pamti samo poslednjih 100 RequestId: nakon ovog prozora prazna provjera ne
                // dokazuje da racun nije fiskalizovan pa ide na ručnu provjeru (needs_reconcile).
                'reconcile_window_minutes' => (int) env('FISCALIZATION_BA_SRP_RECONCILE_WINDOW_MINUTES', 30),
                // Najmanje cekanje poslije nepoznatog ishoda prije provjere (zahtjev moze jos biti u obradi).
                'reconcile_min_wait_seconds' => (int) env('FISCALIZATION_BA_SRP_RECONCILE_MIN_WAIT_SECONDS', 30),
                'lease_seconds' => 120,
            ],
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

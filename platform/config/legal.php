<?php

// Pruzalac usluge (impressum, politika privatnosti, uslovi). Proizvod firme Technetis s.p.
// Poznato iz ostalih proizvoda iste firme: pun naziv, Banja Luka, office@technetis.net. Adresa,
// JIB i telefon se upisuju kroz env na serveru; dok nisu upisani, stranica pokazuje vidljiv
// placeholder (nikad izmisljen podatak).
return [
    'company' => [
        'name' => env('LEGAL_COMPANY_NAME') ?: 'Technetis',
        'legal_name' => env('LEGAL_COMPANY_LEGAL_NAME') ?: '„TECHNETIS“ Željko Džafić s.p.',
        'address' => env('LEGAL_COMPANY_ADDRESS') ?: 'Starine Novaka 12, 78000 Banja Luka',
        'country' => env('LEGAL_COMPANY_COUNTRY') ?: 'Bosna i Hercegovina',
        'tax_id' => env('LEGAL_COMPANY_TAX_ID') ?: '4509320950001',
        'email' => env('LEGAL_COMPANY_EMAIL') ?: 'office@technetis.net',
        'phone' => env('LEGAL_COMPANY_PHONE') ?: '+387 51 462 792',
        'privacy_email' => env('LEGAL_PRIVACY_EMAIL', env('LEGAL_COMPANY_EMAIL') ?: 'office@technetis.net'),
    ],

    /*
     | Javne pravne stranice: /uslovi-koristenja, /politika-privatnosti, /politika-kolacica, /obrada-podataka,
     | /pravne-informacije, /zahtjev-podataka (docs/LEGAL.md).
     |
     | `reviewed` (LEGAL_REVIEWED, zadano FALSE) se postavlja na true TEK poslije pisanog odobrenja advokata.
     | Dok je false: svaka pravna stranica prikazuje baner "Nacrt dokumenta, nije pravno pregledan", ima meta
     | noindex, nije u sitemap-u i (u produkciji) admin paneli prikazuju upozorenje. Klauzule koje traže advokata
     | nose vidljivu oznaku `pending_tag` u tekstu nezavisno od zastavice.
     */
    'reviewed' => (bool) env('LEGAL_REVIEWED', false),

    // Verzija paketa dokumenata; upisuje se uz pristanak pri registraciji (audit `terms_version`).
    'version' => '2026-12-draft-1',
    'updated_at' => '2026-12-14',

    'pending_tag' => '[ČEKA PRAVNI PREGLED]',
    'verify_tag' => '[PROVJERA]',

    // Interna pretpostavka roka odgovora na zahtjev ispitanika (dani) [PROVJERA, advokat].
    'request_response_days' => (int) env('LEGAL_REQUEST_RESPONSE_DAYS', 30),

    // Hosting i mrežna infrastruktura nisu vidljivi iz konfiguracije aplikacije; navedeni su prema
    // docs/DEPLOY-COOLIFY-nadjitermin.md (Hetzner + Cloudflare). Regije se potvrđuju prije objave.
    'hosting' => array_values(array_filter(array_map('trim', explode(',', (string) env('LEGAL_HOSTING_PROVIDERS', 'hetzner,cloudflare'))))),
];

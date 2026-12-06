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
];

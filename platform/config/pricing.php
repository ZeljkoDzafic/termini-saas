<?php

// Cjenovnik za biznise (/za-biznise). Odluka vlasnika proizvoda 2026-12-10 (nize od dvije ponudjene opcije):
// Start 25 KM (1-2 osobe), srednji 49 KM, najvisi 89 KM + 25 KM po dodatnoj lokaciji,
// Start 30 dana besplatno za jednu osobu (osoblje). Osnovna valuta je KM; EUR, RSD i MKD su okvirni
// preracuni (1 EUR = 1,95583 KM; RSD i MKD zaokruzeno) i stranica ih tako i oznacava.
// Mijenja se SAMO ovdje; stranica cita odavde.
return [
    'currencies' => [
        'BAM' => ['label' => 'KM', 'start' => 25, 'pro' => 49, 'business' => 89, 'extra_location' => 25],
        'EUR' => ['label' => '€', 'start' => 13, 'pro' => 25, 'business' => 45, 'extra_location' => 13],
        'RSD' => ['label' => 'RSD', 'start' => 1500, 'pro' => 2900, 'business' => 5300, 'extra_location' => 1500],
        'MKD' => ['label' => 'MKD', 'start' => 800, 'pro' => 1550, 'business' => 2800, 'extra_location' => 800],
    ],
    // Zadana valuta po jeziku stranice; posjetilac je mijenja preklopnikom.
    'default_currency' => [
        'bs' => 'BAM', 'sr' => 'BAM', 'sr-Cyrl' => 'BAM', 'hr' => 'EUR', 'sl' => 'EUR', 'mk' => 'MKD', 'en' => 'EUR',
    ],
    'plans' => [
        'start' => ['staff' => 2, 'locations' => 1, 'featured' => false, 'trial_days' => 30],
        'pro' => ['staff' => 6, 'locations' => 1, 'featured' => true, 'trial_days' => null],
        'business' => ['staff' => null, 'locations' => null, 'featured' => false, 'trial_days' => null],
    ],
    // Adresa za upite biznisa; bez nje se dugme "Javite nam se" ne prikazuje.
    'contact_email' => env('SALES_CONTACT_EMAIL'),
];

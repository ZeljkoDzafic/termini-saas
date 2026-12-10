<?php

// Cjenovnik za biznise (/za-biznise). Odluka vlasnika proizvoda 2026-12-10 (nize od dvije ponudjene opcije):
// Start 25 KM (1-2 osobe), srednji 49 KM, najvisi 89 KM + 25 KM po dodatnoj lokaciji,
// Start 30 dana besplatno za jednog doktora. Osnovna valuta je KM; EUR, RSD i MKD su okvirni
// preracuni (1 EUR = 1,95583 KM; RSD i MKD zaokruzeno) i stranica ih tako i oznacava.
// Mijenja se SAMO ovdje; stranica cita odavde.
return [
    'currencies' => [
        'BAM' => ['label' => 'KM', 'start' => 25, 'practice' => 49, 'clinic' => 89, 'extra_location' => 25],
        'EUR' => ['label' => '€', 'start' => 13, 'practice' => 25, 'clinic' => 45, 'extra_location' => 13],
        'RSD' => ['label' => 'RSD', 'start' => 1500, 'practice' => 2900, 'clinic' => 5300, 'extra_location' => 1500],
        'MKD' => ['label' => 'MKD', 'start' => 800, 'practice' => 1550, 'clinic' => 2800, 'extra_location' => 800],
    ],
    // Zadana valuta po jeziku stranice; posjetilac je mijenja preklopnikom.
    'default_currency' => [
        'bs' => 'BAM', 'sr' => 'BAM', 'sr-Cyrl' => 'BAM', 'hr' => 'EUR', 'sl' => 'EUR', 'mk' => 'MKD', 'en' => 'EUR',
    ],
    'plans' => [
        'start' => ['doctors' => 2, 'locations' => 1, 'featured' => false, 'trial_days' => 30],
        'practice' => ['doctors' => 6, 'locations' => 1, 'featured' => true, 'trial_days' => null],
        'clinic' => ['doctors' => null, 'locations' => null, 'featured' => false, 'trial_days' => null],
    ],
    // Adresa za upite ordinacija; bez nje se dugme "Javite nam se" ne prikazuje.
    'contact_email' => env('SALES_CONTACT_EMAIL'),
];

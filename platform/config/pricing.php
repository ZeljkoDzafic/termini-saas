<?php

// Cjenovnik za ordinacije (/za-ordinacije). Odluka vlasnika proizvoda 2026-12-05:
// Start 30 KM (1-2 doktora), Ordinacija 60 KM, Klinika 90 KM + 30 KM po dodatnoj lokaciji,
// Start 30 dana besplatno za jednog doktora. Osnovna valuta je KM; EUR, RSD i MKD su okvirni
// preracuni (1 EUR = 1,95583 KM; RSD i MKD zaokruzeno) i stranica ih tako i oznacava.
// Mijenja se SAMO ovdje; stranica cita odavde.
return [
    'currencies' => [
        'BAM' => ['label' => 'KM', 'start' => 30, 'practice' => 60, 'clinic' => 90, 'extra_location' => 30],
        'EUR' => ['label' => '€', 'start' => 15, 'practice' => 30, 'clinic' => 45, 'extra_location' => 15],
        'RSD' => ['label' => 'RSD', 'start' => 1800, 'practice' => 3500, 'clinic' => 5300, 'extra_location' => 1800],
        'MKD' => ['label' => 'MKD', 'start' => 950, 'practice' => 1850, 'clinic' => 2800, 'extra_location' => 950],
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

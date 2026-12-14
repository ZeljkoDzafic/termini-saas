<?php

/*
 * Cjenovnik za biznise (/za-biznise, /cijene). JEDINI izvor cijena za javne stranice, komponentu <x-pricing.plans>,
 * panel "Plan i potrosnja" i platform widget. Odluka vlasnika proizvoda 2026-12-10 (nize od dvije ponudjene opcije):
 * Start 25 KM (1-2 osobe), srednji 49 KM, najvisi 89 KM + 25 KM po dodatnoj lokaciji,
 * Start 30 dana besplatno za jednu osobu (osoblje). Osnovna valuta je KM; EUR, RSD i MKD su okvirni
 * preracuni (1 EUR = 1,95583 KM; RSD i MKD zaokruzeno) i stranica ih tako i oznacava.
 * Mijenja se SAMO ovdje; stranice citaju odavde.
 *
 * Ogranicenja `staff` i `locations` zive ovdje uz plan i PlanCatalog ih cita odavde preko `pricing_key` iz
 * config/plans.php (cijena na stranici i ogranicenje u aplikaciji nikad nisu dvije razlicite brojke); ostali limiti,
 * kanali i funkcije su u config/plans.php. Naziv i opis plana su lang kljucevi `ui.b2b_plan_<plan>` i `ui.b2b_plan_<plan>_for`.
 *
 * Sema plana:
 *   plan_code      kod plana (isti kao subscriptions.plan_code i config/plans.php)
 *   price          [valuta => iznos|null]; null = "Cijena na upit"
 *   extra_location [valuta => iznos|null] ili null ako se dodatna lokacija ne naplacuje
 *   limits         ['staff' => int|null, 'locations' => int|null]; null = neogranicen broj
 *   trial_days     broj dana probnog perioda ili null
 *   proposed       true = iznos je samo PRIJEDLOG i javno se prikazuje tek uz PRICING_PUBLISH_PROPOSED=true
 */
return [
    'currencies' => [
        'BAM' => ['label' => 'KM'],
        'EUR' => ['label' => '€'],
        'RSD' => ['label' => 'RSD'],
        'MKD' => ['label' => 'MKD'],
    ],
    // Zadana valuta po jeziku stranice; posjetilac je mijenja preklopnikom.
    'default_currency' => [
        'bs' => 'BAM', 'sr' => 'BAM', 'sr-Cyrl' => 'BAM', 'hr' => 'EUR', 'sl' => 'EUR', 'mk' => 'MKD', 'en' => 'EUR',
    ],
    'period' => 'month',
    // Kod preporucenog plana (oznaka "Najcesci izbor") ili null.
    'recommended' => 'pro',
    // Zastavica za iznose oznacene `proposed`; zadano ne objavljuje nista neodlucno.
    'publish_proposed' => (bool) env('PRICING_PUBLISH_PROPOSED', false),
    // Adresa za upite biznisa; bez nje se dugme "Javite nam se" ne prikazuje.
    'contact_email' => env('SALES_CONTACT_EMAIL'),
    // Dugme plana kad je cijena postavljena: ruta prijave biznisa.
    'cta_route' => 'signup.practice',
    'plans' => [
        'start' => [
            'plan_code' => 'start',
            'price' => ['BAM' => 25, 'EUR' => 13, 'RSD' => 1500, 'MKD' => 800],
            'extra_location' => null,
            'limits' => ['staff' => 2, 'locations' => 1],
            'trial_days' => 30,
            'proposed' => false,
        ],
        'pro' => [
            'plan_code' => 'pro',
            'price' => ['BAM' => 49, 'EUR' => 25, 'RSD' => 2900, 'MKD' => 1550],
            'extra_location' => null,
            'limits' => ['staff' => 6, 'locations' => 1],
            'trial_days' => null,
            'proposed' => false,
        ],
        'business' => [
            'plan_code' => 'business',
            'price' => ['BAM' => 89, 'EUR' => 45, 'RSD' => 5300, 'MKD' => 2800],
            'extra_location' => ['BAM' => 25, 'EUR' => 13, 'RSD' => 1500, 'MKD' => 800],
            'limits' => ['staff' => null, 'locations' => null],
            'trial_days' => null,
            'proposed' => false,
        ],
    ],
];

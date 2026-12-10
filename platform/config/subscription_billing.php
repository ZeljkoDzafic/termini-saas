<?php

declare(strict_types=1);

// Naplata pretplate (spec 004 X23). ISKLJUCENO dok `driver` nije podesen (prazno): plan tada mijenja
// iskljucivo platformski admin. Tajne dolaze samo iz env-a i nikad se ne loguju.
return [
    // Vrijednosti: `stripe` (potrebni kljucevi i Price ID-evi), `monri` (nije implementirano), `fake` (samo van produkcije).
    'driver' => env('SUBSCRIPTION_BILLING_DRIVER'),

    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // Stripe Price ID po kodu plana iz config/plans.php (samo placeni planovi).
        'prices' => [
            'start' => env('STRIPE_PRICE_START'),
            'pro' => env('STRIPE_PRICE_PRO'),
            'business' => env('STRIPE_PRICE_BUSINESS'),
        ],
    ],

    'fake' => [
        'secret' => env('SUBSCRIPTION_BILLING_FAKE_SECRET'),
    ],
];

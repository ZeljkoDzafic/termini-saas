<?php

declare(strict_types=1);

// Naplata pretplate (spec 004 X23). ISKLJUCENO dok `driver` nije podesen (prazno): plan tada mijenja
// iskljucivo platformski admin. Tajne dolaze samo iz env-a i nikad se ne loguju.
return [
    // PAYMENTS_DRIVER=manual|monri|stripe (zadano `manual`; stari naziv SUBSCRIPTION_BILLING_DRIVER i dalje vazi kao rezerva).
    // `manual`: uplatnica/virman + rucna potvrda platformskog admina, aktivan tek uz podatke primaoca (fail-closed).
    // `stripe` (potrebni kljucevi i Price ID-evi), `monri` (nije implementirano), `fake` (samo van produkcije).
    'driver' => env('PAYMENTS_DRIVER', env('SUBSCRIPTION_BILLING_DRIVER', 'manual')),

    // Rucno placanje: primalac je platforma (config/legal.php `company`), racun banke iz okruzenja.
    'manual' => [
        'bank_name' => env('PAYMENTS_MANUAL_BANK_NAME'),
        'bank_account' => env('PAYMENTS_MANUAL_BANK_ACCOUNT'),
        'due_days' => (int) env('PAYMENTS_MANUAL_DUE_DAYS', 7),
        'reminder_days_before' => (int) env('PAYMENTS_MANUAL_REMINDER_DAYS_BEFORE', 2),
    ],

    // Iznos naloga NIJE izmisljen: PAYMENTS_SUBSCRIPTION_AMOUNT_<PLAN>_MINOR (npr. ..._PRO_MINOR=4900 za 49,00) ima prednost, inace se
    // uzima mjesecna cijena iz config/pricing.php u valuti PAYMENTS_SUBSCRIPTION_CURRENCY; bez oba nalog se ne izdaje.
    'amount' => [
        'currency' => env('PAYMENTS_SUBSCRIPTION_CURRENCY', 'BAM'),
        'start_minor' => env('PAYMENTS_SUBSCRIPTION_AMOUNT_START_MINOR'),
        'pro_minor' => env('PAYMENTS_SUBSCRIPTION_AMOUNT_PRO_MINOR'),
        'business_minor' => env('PAYMENTS_SUBSCRIPTION_AMOUNT_BUSINESS_MINOR'),
    ],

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

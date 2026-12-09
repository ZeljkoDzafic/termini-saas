<?php

// SaaS planovi, probni period i ogranicenja (P2-03 / T-11). Jedini izvor istine za LIMITE; cijene
// za javnu stranicu ostaju u config/pricing.php, a plan ih povezuje kroz `pricing_key`.
//
// Kad je `pricing_key` postavljen, ogranicenja `staff` (pricing: doctors) i `locations`
// (pricing: locations) se citaju iz config/pricing.php, da cijena na stranici i ogranicenje u
// aplikaciji nikad ne budu dvije razlicite brojke. `null` kod limita znaci "bez ogranicenja".
//
// FAIL-CLOSED: nepoznat plan, istekao probni period, otkazana pretplata i biznis bez pretplate
// dobijaju `free` ogranicenja (vidi App\Domain\Billing\Plans\EntitlementService). Prava naplata
// pretplate (recurring) nije implementirana: bez konfigurisanog platnog provajdera plan mijenja
// iskljucivo platformski admin (platform panel); biznis sam ne moze "kupiti" plan.
return [
    // Plan koji biznis dobija pri registraciji i trajanje probnog perioda (odluka vlasnika
    // 2026-12-05: 30 dana; SignupService::TRIAL_DAYS cita odavde).
    'signup_plan' => 'start',
    'trial_days' => 30,

    // Biznis bez ijednog reda u `subscriptions` (npr. kreiran u platform panelu) je na ovom planu.
    // Podrazumijevano `free` (fail-closed); phpunit.xml ga podize da postojeci testovi ne zavise
    // od pretplate.
    'unsubscribed_plan' => env('PLANS_UNSUBSCRIBED_PLAN', 'free'),

    // Koliko dana nakon isteka placenog perioda (past_due / istekao period) plan ostaje aktivan.
    'past_due_grace_days' => 7,

    // Vremenska zona po kojoj se racuna kalendarski mjesec za mjesecna ogranicenja.
    'billing_timezone' => 'Europe/Sarajevo',

    'plans' => [
        'free' => [
            'rank' => 0,
            'pricing_key' => null,
            'limits' => ['staff' => 1, 'locations' => 1, 'appointments_per_month' => 30, 'reminder_messages_per_month' => 0],
            // Podsjetnik e-mailom je uvijek dozvoljen; poruke preko SMS/OTT kanala su ogranicene planom.
            'channels' => ['email'],
            'features' => [],
        ],
        'start' => [
            'rank' => 1,
            'pricing_key' => 'start',
            'limits' => ['appointments_per_month' => 150, 'reminder_messages_per_month' => 100],
            'channels' => ['email', 'telegram', 'viber'],
            'features' => [],
        ],
        'pro' => [
            'rank' => 2,
            'pricing_key' => 'practice',
            'limits' => ['appointments_per_month' => 600, 'reminder_messages_per_month' => 500],
            'channels' => ['email', 'telegram', 'viber', 'whatsapp', 'sms'],
            'features' => ['deposits', 'vouchers', 'packages'],
        ],
        'business' => [
            'rank' => 3,
            'pricing_key' => 'clinic',
            'limits' => ['appointments_per_month' => null, 'reminder_messages_per_month' => null],
            'channels' => ['email', 'telegram', 'viber', 'whatsapp', 'sms'],
            'features' => ['deposits', 'vouchers', 'packages'],
        ],
    ],
];

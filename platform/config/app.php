<?php

return [

    'name' => env('APP_NAME', 'NađiTermin'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    // Aplikacija i baza rade u UTC (ADR T-0006, port dental-saas ADR-0023). Prikaz ide kroz vremensku zonu
    // lokacije (`locations.timezone`), nikad kroz globalnu postavku. Ranije hardkodirano 'Europe/Sarajevo' je pri
    // upisu u timestamptz kolone (sesija baze UTC) pomjerilo vrijeme za 1-2 sata. Mijenja se samo uz isti
    // DB_TIMEZONE (config/database.php); `deploy:check` provjerava.
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    // Rezerva za prikaz vremena osoblju kad biznis nema lokaciju (DisplayTimezone).
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Europe/Sarajevo'),

    // Osnovni jezik: srpski (latinica). Vidi SetUiLocale::FALLBACK_LOCALE — tri mjesta moraju
    // nositi istu vrijednost (ovo, middleware, DEFAULT kolone users.locale).
    'locale' => env('APP_LOCALE', 'sr'),

    'fallback_locale' => 'en',

    'faker_locale' => 'en_US',

    'key' => env('APP_KEY'),

    'cipher' => 'AES-256-CBC',

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];

<?php

return [

    'name' => env('APP_NAME', 'NađiTermin'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    'timezone' => 'Europe/Sarajevo',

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

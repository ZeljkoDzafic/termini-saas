<?php

declare(strict_types=1);

return [

    /*
     * Dvosmjerna Google Calendar sinhronizacija je iza feature flag-a i podrazumijevano ISKLJUCENA.
     * Kredencijali (OAuth client) dolaze isključivo iz okruzenja — nikad iz repoa. Bez
     * GOOGLE_CALENDAR_CLIENT_ID/SECRET flag nema efekta (CalendarSyncFeature::googleEnabled()).
     *
     * Postavljanje (jednom, po platformi): Google Cloud Console -> OAuth client (Web), redirect URI =
     * APP_URL/kalendar/google/povratak, scope https://www.googleapis.com/auth/calendar.events.
     * Produkcijska upotreba trazi Google verifikaciju aplikacije (osjetljivi scope) — vidi
     * docs/product/CRM-KONKURENCIJA.md.
     */
    'google' => [
        'enabled' => (bool) env('CALENDAR_SYNC_GOOGLE_ENABLED', false),
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        'scope' => 'https://www.googleapis.com/auth/calendar.events',
        'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url' => 'https://oauth2.googleapis.com/token',
        'api_base' => 'https://www.googleapis.com/calendar/v3',
    ],

    /*
     * Prozor uvoza zauzeca iz vanjskog kalendara (dana unaprijed) i trajanje HTTP poziva.
     */
    'pull_days_ahead' => 60,
    'http_timeout' => 15,
];

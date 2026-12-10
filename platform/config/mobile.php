<?php

declare(strict_types=1);

// Mobilna aplikacija osoblja (spec 004 X21). Push je ISKLJUCEN dok se eksplicitno ne ukljuci i dok
// FCM/APNs kredencijali ne postoje; bez toga ruta za registraciju uredjaja vraca 404 i nista se ne
// pohranjuje. Samo registracija tokena je u kodu; stvarno slanje je adapter koji se dodaje uz kredencijale.
return [
    'push_enabled' => (bool) env('MOBILE_PUSH_ENABLED', false),
];

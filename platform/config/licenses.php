<?php

declare(strict_types=1);

/**
 * T110 — parametri obavjestenja o skorom isteku licence (FR-014,
 * docs/product/DENTIST-PROFILES.md "Licenca"), izdvojeni iz koda da se prozor moze podesavati
 * bez redeploya (isti razlog kao config/triage.php).
 */
return [

    /*
     * Broj dana prije `provider_licenses.expires_on` unutar kojeg komanda
     * `licenses:notify-expiring` generise obavjestenje o skorom isteku.
     *
     * NAPOMENA (prijavljen nalaz, ne implementirano): DENTIST-PROFILES.md trazi upozorenja na
     * 90, 30 i 7 dana — trenutna implementacija salje JEDNO upozorenje po (licenca, expires_on,
     * organizacija) unutar ovog jednog prozora. Viseslojni raspored (90/30/7) trazi dedup po
     * prozoru i ide uz stvarnu SMS/email integraciju (T306/T1204).
     */
    'expiry_notification_window_days' => (int) env('LICENSE_EXPIRY_NOTIFICATION_WINDOW_DAYS', 30),
];

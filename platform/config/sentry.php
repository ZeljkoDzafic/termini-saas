<?php

declare(strict_types=1);

/**
 * Sentry error tracking (T704 observability). Paket mergu-je ovaj fajl sa svojim defaultima —
 * ovdje su samo svjesna odstupanja.
 *
 * FAIL-SAFE: bez SENTRY_DSN-a integracija ne salje nista (lokalno, CI, staging bez odluke).
 *
 * PRIVATNOST JE OVDJE SIGURNOSNA GRANICA, ne podesavanje (AGENTS.md pravilo 7 — logovi ne smiju
 * sadrzavati anamnezu, token ni signed URL; Sentry je TRECI PRIMALAC svega sto posaljemo):
 *  - send_default_pii MORA ostati false: bez IP adresa, bez user konteksta, bez cookies/headers
 *    sa identitetom. Ne mijenjati bez unosa u docs/security/DPIA.md § Records of Processing i
 *    potpisanog DPA sa Sentry-jem (EU data residency opcija postoji — izabrati EU region pri
 *    kreiranju projekta).
 *  - breadcrumbs.sql_bindings ostaje na paketskom defaultu (false): SQL upiti nad klinickim
 *    tabelama u breadcrumb-u sa bindovima bi bili direktno curenje zdravstvenih podataka.
 */
return [

    'dsn' => env('SENTRY_DSN'),

    // Poklapa se sa APP_ENV da se produkcijski alarmi razlikuju od staginga u istom projektu.
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

    'release' => env('SENTRY_RELEASE'),

    'send_default_pii' => false,

    // Error tracking DA, APM tracing NE (0 po defaultu): trace atributi bi nosili URL-ove i
    // parametre zahtjeva — ista klasa rizika kao logovi (ADR-0009 zabranjuje i koordinate u
    // trace atributima). Ukljucivati samo svjesno, uz pregled sta tacno odlazi.
    'traces_sample_rate' => (float) env('SENTRY_TRACES_SAMPLE_RATE', 0.0),
    'profiles_sample_rate' => (float) env('SENTRY_PROFILES_SAMPLE_RATE', 0.0),
];

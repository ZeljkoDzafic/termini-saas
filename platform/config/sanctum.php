<?php

declare(strict_types=1);
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/**
 * Sanctum — ISKLJUCIVO token mod za pacijentskog mobilnog klijenta (ADR-0017).
 *
 * `stateful` je NAMJERNO PRAZAN: SPA/cookie mod bi samo preslikao problem sesijske autentikacije
 * koji token sloj i treba da rijesi (nema opoziva po uredjaju, browserska politika isteka). Web
 * i Filament ostaju na postojecem sesijskom `web` guardu — ovaj fajl ih ne dira.
 */
return [

    'stateful' => [],

    // Samo token guard; `web` se NE navodi ovdje (vidi komentar iznad).
    'guard' => [],

    /*
     * Rok trajanja tokena u MINUTAMA. Sanctum tretira `null` kao "bez isteka" — to ovdje nije
     * prihvatljivo jer token daje pristup klinickim podacima, pa PatientApiTokenService svejedno
     * uvijek postavlja `expires_at` i pada na 30 dana ako je konfiguracija besmislena
     * (fail-closed). Default: 30 dana.
     */
    'expiration' => (int) env('SANCTUM_TOKEN_EXPIRATION_MINUTES', 43200),

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];

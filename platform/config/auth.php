<?php

declare(strict_types=1);

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | T401: osoblje ordinacije i platform admin se prijavljuju kroz sesijski
    | "web" guard nad App\Models\User (jedini Authenticatable model u ovom
    | projektu — pacijentski portal dijeli isti model, vidi tasks.md T401).
    */

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => User::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | password_reset_tokens tabela ne postoji u db/schema.sql (nije dio
    | trenutnog backloga) — password reset flow nije implementiran, ova
    | sekcija je ovdje samo da AuthManager ima validnu default konfiguraciju.
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,

    /*
     * Dvostepena prijava (kod na e-mail) obavezna za osoblje u panelima ordinacije i platforme.
     * Produkcija: true (deploy:check to provjerava). Lokalno i u testovima: false.
     */
    'staff_mfa_required' => (bool) env('STAFF_MFA_REQUIRED', true),

    /*
     * Port iz dental-saas PX-34: vlasnik biznisa (aktivno `owner_admin` clanstvo) mora imati TOTP (aplikaciju za
     * provjeru), ne samo kod na e-mail. Dok ga ne podesi, panel ga vodi na profil. Podrazumijevano iskljuceno;
     * odluka vlasnika proizvoda (T-0002).
     */
    'owner_totp_required' => (bool) env('STAFF_OWNER_TOTP_REQUIRED', false),
];

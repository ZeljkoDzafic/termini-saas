<?php

declare(strict_types=1);

namespace App\Support\Legal;

/** Registar javnih pravnih stranica: ključ stranice => putanja (isti URL-ovi u svim proizvodima). */
final class LegalPages
{
    /** @var array<string, string> */
    public const PATHS = [
        'terms' => 'uslovi-koristenja',
        'privacy' => 'politika-privatnosti',
        'cookies' => 'politika-kolacica',
        'dpa' => 'obrada-podataka',
        'imprint' => 'pravne-informacije',
        'request' => 'zahtjev-podataka',
    ];

    /** Stare rute (prije ujednačavanja) koje trajno preusmjeravaju na nove. */
    public const LEGACY = [
        'uslovi' => 'terms',
        'privatnost' => 'privacy',
        'kolacici' => 'cookies',
        'impressum' => 'imprint',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::PATHS);
    }

    public static function url(string $key): string
    {
        return url('/'.self::PATHS[$key]);
    }

    /**
     * Parametri koje svaki tekst u lang/legal.php smije koristiti.
     *
     * @return array<string, string|int>
     */
    public static function params(): array
    {
        return [
            'pending' => (string) config('legal.pending_tag'),
            'verify' => (string) config('legal.verify_tag'),
            'company' => (string) (config('legal.company.legal_name') ?: '[POPUNITI]'),
            'brand' => (string) config('app.name'),
            'email' => (string) (config('legal.company.privacy_email') ?: '[POPUNITI]'),
            'version' => (string) config('legal.version'),
            'days' => (int) config('legal.request_response_days'),
            'grace' => (int) config('privacy.deletion_grace_days'),
            'confirm_minutes' => (int) config('privacy.deletion_confirm_minutes'),
            'optin_hours' => (int) round(((int) config('notifications.opt_in.token_ttl_minutes')) / 60),
        ];
    }
}

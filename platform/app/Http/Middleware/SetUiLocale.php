<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Directory\Languages\UiLocale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * T1104 (FR-011): postavlja UI locale interfejsa za tekuci zahtjev.
 *
 * Redoslijed izvora — prvi pogodak pobjedjuje:
 *   1. prijavljen korisnik: `users.locale` (korisnikova eksplicitna preferenca);
 *   2. gost sa sesijom: `session('ui_locale')` (izbor jezika bez naloga);
 *   3. gost bez izbora: `Accept-Language` zaglavlje browsera;
 *   4. fallback: 'sr' (isto sto i DEFAULT kolone users.locale i config app.locale).
 *
 * Podrzan skup je UiLocale::values() (tacno 6 jezika, FR-011) + 'sr-Cyrl' kao PISMO-varijanta
 * srpskog (cirilica; lang/sr-Cyrl/ui.php) — varijanta pisma NIJE sedmi jezik, pa UiLocale enum
 * namjerno ostaje na 6 vrijednosti. Sve van tog skupa (npr. 'de' — validan jezik USLUGE u
 * provider_languages/location_languages, vidi ADR-0012) se ignorise i pada na sljedeci izvor.
 *
 * Registracija (bootstrap/app.php, unutar ->withMiddleware(...)):
 *   $middleware->web(append: \App\Http\Middleware\SetUiLocale::class);
 */
final class SetUiLocale
{
    /**
     * Cirilicna varijanta srpskog — jedina podrzana pismo-varijanta (FR-011: "latinica i
     * cirilica"); bs/hr/sl su iskljucivo latinica, mk iskljucivo cirilica, pa samo sr ima obje.
     */
    public const string SERBIAN_CYRILLIC = 'sr-Cyrl';

    /**
     * Osnovni jezik platforme: srpski, latinica (proizvodna odluka, 2026-08-15). Vazi za gosta
     * bez ijednog signala — bez naloga, bez izbora u sesiji i bez upotrebljivog Accept-Language
     * zaglavlja (curl, botovi). Mora se poklapati sa `config('app.locale')` i sa DEFAULT
     * vrijednoscu kolone `users.locale` (migracija 0001_01_01_000023), inace se "osnovni jezik"
     * razlikuje zavisno od toga ko pita.
     */
    public const string FALLBACK_LOCALE = 'sr';

    /**
     * Jezici koje korisnik moze izabrati u prekidacu — sest iz UiLocale plus cirilicna varijanta
     * srpskog. Redoslijed je redoslijed prikaza.
     *
     * @return list<string>
     */
    public static function selectable(): array
    {
        return ['sr', self::SERBIAN_CYRILLIC, 'bs', 'hr', 'sl', 'mk', 'en'];
    }

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolveLocale($request));

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }

    private function resolveLocale(Request $request): string
    {
        $user = $request->user();

        if ($user instanceof User) {
            $normalized = $this->normalize($user->locale);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        if ($request->hasSession()) {
            $sessionLocale = $request->session()->get('ui_locale');

            if (is_string($sessionLocale)) {
                $normalized = $this->normalize($sessionLocale);

                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        // Symfony vraca jezike iz Accept-Language sortirane po q-faktoru, u underscore obliku
        // (npr. 'sr_Cyrl', 'en_GB') — normalize() to svodi na nas podrzani skup. Oprez: kad je
        // Accept-Language header odsutan ili prazan, getLanguages() ne vraca prazan niz nego
        // [Symfony defaultLocale] == ['en'] — bez ove provjere gost bez ikakvog signala
        // (curl, botovi) bi dobio engleski umjesto FALLBACK_LOCALE.
        $acceptLanguage = trim((string) $request->headers->get('Accept-Language', ''));

        foreach ($acceptLanguage === '' ? [] : $request->getLanguages() as $candidate) {
            $normalized = $this->normalize($candidate);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return self::FALLBACK_LOCALE;
    }

    /**
     * Svodi proizvoljan locale tag na podrzani skup: 'sr-Cyrl'/'sr_Cyrl' -> 'sr-Cyrl',
     * 'en-GB' -> 'en', 'sr-Latn' -> 'sr'; sve nepodrzano (npr. 'de') -> null.
     */
    private function normalize(string $locale): ?string
    {
        $locale = str_replace('_', '-', trim($locale));

        $parts = array_map('strtolower', explode('-', $locale));
        $base = $parts[0];

        // 'sr-Cyrl', 'sr-Cyrl-RS' => cirilica; 'sr', 'sr-RS', 'sr-Latn' => latinica.
        if ($base === 'sr' && in_array('cyrl', array_slice($parts, 1), true)) {
            return self::SERBIAN_CYRILLIC;
        }

        return in_array($base, UiLocale::values(), true) ? $base : null;
    }
}

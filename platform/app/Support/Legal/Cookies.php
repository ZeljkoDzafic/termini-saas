<?php

declare(strict_types=1);

namespace App\Support\Legal;

/**
 * Kolačići i slične tehnologije koje aplikacija STVARNO koristi (nema analitike ni marketinga).
 * Naziv kolačića i rok dolaze iz konfiguracije sesije; baner nije potreban jer nema neesencijalnih kolačića.
 * Service worker (public/sw.js) namjerno ništa ne kešira, pa PWA keš nije naveden.
 */
final class Cookies
{
    /** @return list<array{key: string, name: string, lifetime: string}> */
    public static function inventory(): array
    {
        $minutes = (int) config('session.lifetime', 120);

        return [
            ['key' => 'session', 'name' => (string) config('session.cookie'), 'lifetime' => $minutes.' min'],
            ['key' => 'xsrf', 'name' => 'XSRF-TOKEN', 'lifetime' => $minutes.' min'],
            ['key' => 'locale', 'name' => 'ui_locale (vrijednost u sesiji)', 'lifetime' => $minutes.' min'],
        ];
    }

    /** Baner pristanka je potreban samo ako postoji bar jedan neesencijalan kolačić. */
    public static function needsBanner(): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Middleware\SetUiLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Skrivena marketinska stranica (/predstavljanje), link koji vlasnik salje stomatolozima.
 *
 * - /predstavljanje/{jezik}: stranica na jeziku iz linka (en, hr, sl, mk, bs, sr, sr-cyrl); jezik
 *   ostaje u adresi i pamti se kao izbor posjetioca. Birac jezika vraca na isti link sa novim jezikom.
 * - /predstavljanje bez jezika: srpski latinica, osim ako je posjetilac vec sam izabrao jezik.
 *   Accept-Language preglednika se ovdje namjerno ne slijedi (odluka vlasnika proizvoda).
 */
final class PitchPageController
{
    private const array LOCALES = [
        'bs' => 'bs',
        'sr' => 'sr',
        'sr-latn' => 'sr',
        'sr-cyrl' => SetUiLocale::SERBIAN_CYRILLIC,
        'hr' => 'hr',
        'sl' => 'sl',
        'mk' => 'mk',
        'en' => 'en',
    ];

    public function show(Request $request): View
    {
        $chosen = $request->hasSession() ? $request->session()->get('ui_locale') : null;

        if ($request->user() === null && ! is_string($chosen)) {
            app()->setLocale(SetUiLocale::FALLBACK_LOCALE);
        }

        return view('public.pitch');
    }

    public function withLocale(Request $request, string $jezik): View|RedirectResponse
    {
        $locale = self::LOCALES[strtolower($jezik)] ?? null;

        abort_if($locale === null, 404);

        // Kanonski oblik u adresi (npr. /predstavljanje/sr-cyrl), a stranica se prikazuje na tom
        // jeziku i jezik ostaje vidljiv u linku koji se dijeli.
        $slug = self::slug($locale);

        if ($jezik !== $slug) {
            return redirect()->route('public.pitch.locale', ['jezik' => $slug]);
        }

        $request->session()->put('ui_locale', $locale);
        app()->setLocale($locale);

        return view('public.pitch');
    }

    public static function slug(string $locale): string
    {
        return strtolower($locale);
    }

    /**
     * Ako je posjetilac promijenio jezik birac jezika na /predstavljanje/{jezik}, povratak mora ici
     * na novi jezik u adresi (inace bi stari jezik iz URL-a pregazio izbor).
     */
    public static function localizedBack(string $previousUrl, string $locale): ?string
    {
        $path = (string) parse_url($previousUrl, PHP_URL_PATH);

        return preg_match('#^/predstavljanje(/[A-Za-z-]+)?/?$#', $path) === 1
            ? route('public.pitch.locale', ['jezik' => self::slug($locale)])
            : null;
    }
}

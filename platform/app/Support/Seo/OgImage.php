<?php

declare(strict_types=1);

namespace App\Support\Seo;

/**
 * URL Open Graph slike za jezik posjetioca. Slike po jeziku su dizajnerski asset (`public/images/og-nadjitermin-<jezik>.png`,
 * 1200x630); dok neka ne postoji, vazi zadana `og-nadjitermin.png`. Jezik se ne pretpostavlja iz korisnickog unosa:
 * dozvoljeni su samo podrzani lokali, pa nema traversala po putanji.
 */
final class OgImage
{
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    private const string DEFAULT = 'og-nadjitermin.png';

    public static function url(string $locale): string
    {
        $file = self::DEFAULT;

        if (in_array($locale, self::LOCALES, true) && is_file(public_path('images/og-nadjitermin-'.$locale.'.png'))) {
            $file = 'og-nadjitermin-'.$locale.'.png';
        }

        return url('/images/'.$file);
    }
}

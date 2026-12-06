<?php

declare(strict_types=1);

namespace App\Support\Languages;

use App\Domain\Directory\Languages\Iso6391Languages;
use Locale;

/**
 * Cisto prezentacioni sloj (T1101, i javni direktorijum) — pretvara ISO 639-1 kod u citljiv
 * naziv jezika (npr. "de" -> "njemacki") preko ext-intl (App\Domain\Directory\Languages namjerno
 * ne zna nista o UI-u, samo o validaciji koda i CRUD-u nad provider_languages/location_languages).
 * NIJE domenska logika i ne duplira App\Domain\Directory\Languages\* — samo cita vec postojeci
 * Iso6391Languages::CODES da napravi opcije za Select/badge. Koriste ga i Filament Practice
 * resursi (jezici) i javni Livewire direktorijum — zato zajednicka lokacija u app/Support/, ne
 * app/Filament/Practice/Support/ (nema Filament zavisnost, cisto standardna PHP klasa).
 */
final class LanguageLabel
{
    /**
     * @return array<string, string> kod => citljiv naziv, sortirano po nazivu
     */
    public static function options(): array
    {
        $options = [];

        foreach (Iso6391Languages::CODES as $code) {
            $options[$code] = self::forCode($code);
        }

        asort($options, SORT_STRING | SORT_FLAG_CASE);

        return $options;
    }

    public static function forCode(string $code): string
    {
        // (string) cast normalizuje i eventualni `false` povratak (ICU greska) u '' — Locale::
        // getDisplayLanguage inace vraca sam kod nazad ako nema podatak za tu kombinaciju
        // (npr. rijedak kod + trenutni UI locale), u kom slucaju je kod i dalje citljiviji od ''.
        // ICU 'sr' je cirilica, a nas 'sr' jezik je latinica (sr-Cyrl je zaseban).
        $uiLocale = match (app()->getLocale()) {
            'sr' => 'sr_Latn',
            'sr-Cyrl' => 'sr_Cyrl',
            default => app()->getLocale(),
        };
        $label = (string) Locale::getDisplayLanguage($code, $uiLocale);

        if ($label === '' || $label === $code) {
            $label = (string) Locale::getDisplayLanguage($code, 'en');
        }

        return $label !== '' ? ucfirst($label) : strtoupper($code);
    }
}

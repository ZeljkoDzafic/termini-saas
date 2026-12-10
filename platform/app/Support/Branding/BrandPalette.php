<?php

declare(strict_types=1);

namespace App\Support\Branding;

/**
 * Brend paleta za Filament panele.
 *
 * Javni web boje cita iz `resources/css/app.css` (`@theme` blok) — Filament ne cita taj fajl nego
 * gradi vlastite CSS varijable iz PHP niza, pa se ista skala mora dati i ovdje. To je jedina
 * duplikacija u cijelom brendingu i namjerno je svedena na JEDNU klasu: kad se paleta mijenja,
 * mijenjaju se dva mjesta i oba su navedena u docs/operations/BRAND-ASSETS.md.
 *
 * Vrijednosti su `R, G, B` stringovi jer Filament tako ocekuje shade mapu (ne hex).
 */
final class BrandPalette
{
    /**
     * Indigo — ista skala kao `--color-brand-*` u app.css (600 = #5B5BD6).
     *
     * @return array<int, string>
     */
    public static function ink(): array
    {
        return [
            50 => '244, 244, 254',
            100 => '233, 233, 252',
            200 => '212, 212, 248',
            300 => '180, 180, 240',
            400 => '141, 141, 230',
            500 => '112, 112, 220',
            600 => '91, 91, 214',
            700 => '74, 74, 191',
            800 => '60, 60, 155',
            900 => '47, 47, 120',
            950 => '29, 29, 74',
        ];
    }

    /**
     * Koral (ranije mesing) — isto kao `--color-accent-*`. Koristi se kao Filament `warning`, ne kao `primary`:
     * zlato na velikim povrsinama (dugmad, aktivne stavke menija) prelazi u kic, a Filament
     * `primary` boji bas to.
     *
     * @return array<int, string>
     */
    public static function brass(): array
    {
        return [
            50 => '255, 245, 241',
            100 => '255, 231, 222',
            200 => '255, 205, 189',
            300 => '255, 172, 146',
            400 => '245, 135, 106',
            500 => '229, 104, 63',
            600 => '185, 72, 42',
            700 => '154, 59, 35',
            800 => '126, 50, 32',
            900 => '102, 41, 28',
            950 => '66, 26, 18',
        ];
    }

    /**
     * Neutralna skala panela — Filament `gray`. Ovo je, povrsinski gledano, NAJVAZNIJA boja:
     * `gray` u Filamentu nije samo tekst nego i pozadina stranice, ivice kartica, polja i tabela,
     * dakle ~90% svakog ekrana. Filament default (Zinc) je hladno-neutralan i ne dijeli nijednu
     * nijansu sa javnim webom, pa je panel izgledao kao druga aplikacija cim se osoblje prijavi.
     *
     * Skala namjerno NIJE ravnomjerna: svijetli kraj (50-600) su neutralne Apple sistemske sive,
     * iste kao `--color-stone-*`/`--color-canvas-*` u app.css i `--dh-*` tokeni u panel.css
     * (2026-12: ranije topla ivory, koja je curila kroz filter-trake, prazna stanja i separatore
     * i odudarala od hladne #f7f5f2 podloge). Tamni kraj (700-950) je ink navy iz
     * `--color-brand-*` — Filament bas `gray-950` koristi za osnovni tekst, pa naslovi u panelu
     * ispadnu iste boje kao naslovi na javnom webu.
     *
     * @return array<int, string>
     */
    public static function slate(): array
    {
        return [
            50 => '250, 249, 247',
            100 => '243, 241, 238',
            200 => '232, 229, 224',
            300 => '214, 210, 203',
            400 => '143, 138, 130',
            500 => '107, 102, 95',
            600 => '81, 77, 71',
            700 => '58, 55, 51',
            800 => '43, 41, 38',
            900 => '29, 28, 26',
            950 => '18, 17, 16',
        ];
    }
}

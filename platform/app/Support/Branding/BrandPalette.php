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
     * Ink navy — ista skala kao `--color-brand-*` u app.css.
     *
     * @return array<int, string>
     */
    public static function ink(): array
    {
        return [
            50 => '242, 246, 252',
            100 => '227, 236, 248',
            200 => '199, 217, 240',
            300 => '155, 187, 226',
            400 => '103, 149, 207',
            500 => '65, 116, 184',
            600 => '47, 90, 154',
            700 => '40, 73, 124',
            800 => '37, 62, 103',
            900 => '22, 41, 74',
            950 => '13, 26, 49',
        ];
    }

    /**
     * Mesing — isto kao `--color-accent-*`. Koristi se kao Filament `warning`, ne kao `primary`:
     * zlato na velikim povrsinama (dugmad, aktivne stavke menija) prelazi u kic, a Filament
     * `primary` boji bas to.
     *
     * @return array<int, string>
     */
    public static function brass(): array
    {
        return [
            50 => '251, 248, 239',
            100 => '245, 237, 212',
            200 => '236, 217, 164',
            300 => '223, 191, 109',
            400 => '212, 167, 70',
            500 => '194, 143, 48',
            600 => '163, 113, 39',
            700 => '131, 85, 36',
            800 => '109, 68, 35',
            900 => '92, 57, 33',
            950 => '61, 36, 22',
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
     * i odudarala od hladne #f5f5f7 podloge). Tamni kraj (700-950) je ink navy iz
     * `--color-brand-*` — Filament bas `gray-950` koristi za osnovni tekst, pa naslovi u panelu
     * ispadnu iste boje kao naslovi na javnom webu.
     *
     * @return array<int, string>
     */
    public static function slate(): array
    {
        return [
            50 => '250, 250, 252',
            100 => '242, 242, 245',
            200 => '229, 229, 234',
            300 => '209, 209, 214',
            400 => '152, 152, 157',
            500 => '110, 110, 115',
            600 => '81, 81, 84',
            700 => '58, 65, 82',
            800 => '38, 47, 67',
            900 => '22, 41, 74',
            950 => '13, 26, 49',
        ];
    }
}

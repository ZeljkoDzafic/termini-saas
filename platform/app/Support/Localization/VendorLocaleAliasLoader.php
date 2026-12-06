<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Translation\FileLoader;

/**
 * Premoscuje razliku izmedju NASIH locale kodova i onih pod kojima paketi isporucuju prevode.
 *
 * Platforma srpski vodi kao `sr` (latinica) i `sr-Cyrl` (cirilica) — isti kodovi stoje u
 * `users.locale`, u `SetUiLocale::selectable()` i u `<html lang>`. Filament (i vecina drugih
 * paketa) isti jezik isporucuje pod BCP-47 imenima direktorija: `sr_Latn` i `sr_Cyrl`.
 *
 * Laravelov `FileLoader` locale mapira 1:1 na ime direktorija, pa je za locale `sr` trazio
 * `vendor/filament/filament/resources/lang/sr/` — direktorij koji ne postoji. Rezultat NIJE bila greska
 * nego tiho vracanje kljuceva na fallback: cijeli `/practice` i `/platform` panel su se u
 * produkciji prikazivali NA ENGLESKOM ("Sign in", "Email address", "Remember me") dok je javni
 * web na istom zahtjevu bio srpski. Prevodi su cijelo vrijeme bili u slici, samo pod imenom koje
 * niko nije trazio.
 *
 * Alias se primjenjuje ISKLJUCIVO na imenovane prostore paketa (`filament-panels::`, `filament::`,
 * ...) i to TEK kad trazeni locale ne da nista. Nase `lang/sr/*.php` prevode ne dira — za njih
 * ostaje obicno ponasanje, ukljucujuci uobicajen fallback na `config('app.fallback_locale')`.
 *
 * Zasto alias a ne kopiranje prevoda u `lang/vendor/filament-panels/sr/`: kopije zastare cutke.
 * Filament uz svaku verziju dodaje kljuceve, a objavljena kopija ih nema — pa se poslije nadogradnje
 * pojavi engleski string usred srpskog ekrana. Alias uvijek cita ono sto je u instaliranoj verziji.
 *
 * Registracija: `AppServiceProvider::register()` preko `extend('translation.loader')`. Paketi svoje
 * putanje dodaju kroz `callAfterResolving('translator')`, dakle POSLIJE ove zamjene — hintovi
 * zavrse na ovoj instanci i nista se ne gubi.
 */
final class VendorLocaleAliasLoader extends FileLoader
{
    /**
     * Nas locale kod => ime direktorija pod kojim paketi drze isti jezik.
     *
     * Ostalih pet jezika (bs, hr, sl, mk, en) se zovu isto na obje strane i ne trebaju alias.
     *
     * @var array<string, string>
     */
    private const array ALIASES = [
        'sr' => 'sr_Latn',
        'sr-Cyrl' => 'sr_Cyrl',
    ];

    /**
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $lines = parent::load($locale, $group, $namespace);

        // `null` = nasi prevodi iz lang/, `*` = JSON prevodi. Alias vazi samo za pakete.
        if ($lines !== [] || $namespace === null || $namespace === '*') {
            return $lines;
        }

        $alias = self::ALIASES[$locale] ?? null;

        return $alias === null ? $lines : parent::load($alias, $group, $namespace);
    }
}

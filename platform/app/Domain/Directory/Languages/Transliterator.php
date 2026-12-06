<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

/**
 * Rucna (deterministicka) transliteracija cirilica <-> latinica za pretragu
 * (LANGUAGES-I18N.md "Transliteracija za pretragu", `FR-011`) — NAMJERNO bez `intl`
 * transliteratora (drzimo determinizam nezavisno od ICU verzije instalirane na serveru).
 *
 * "Претрага 'Живко' mora naci 'Живко' i obrnuto" se postize preko normalize(): obje varijante
 * (cirilicna i latinicna, sa ili bez dijakritika) se svode na isti kanonski kljuc, pa se
 * poredjenje/indeksiranje radi nad tim kljucem umjesto da se pogadja pismo unosa.
 */
final class Transliterator
{
    /** Srpska/bosanska cirilica -> latinica, digraf-svjesno (Љ/Њ/Џ -> lj/nj/dž). */
    private const array CYRILLIC_TO_LATIN = [
        'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Ђ' => 'Đ', 'Е' => 'E',
        'Ж' => 'Ž', 'З' => 'Z', 'И' => 'I', 'Ј' => 'J', 'К' => 'K', 'Л' => 'L', 'Љ' => 'Lj',
        'М' => 'M', 'Н' => 'N', 'Њ' => 'Nj', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S',
        'Т' => 'T', 'Ћ' => 'Ć', 'У' => 'U', 'Ф' => 'F', 'Х' => 'H', 'Ц' => 'C', 'Ч' => 'Č',
        'Џ' => 'Dž', 'Ш' => 'Š',
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'ђ' => 'đ', 'е' => 'e',
        'ж' => 'ž', 'з' => 'z', 'и' => 'i', 'ј' => 'j', 'к' => 'k', 'л' => 'l', 'љ' => 'lj',
        'м' => 'm', 'н' => 'n', 'њ' => 'nj', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's',
        'т' => 't', 'ћ' => 'ć', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'č',
        'џ' => 'dž', 'ш' => 'š',
    ];

    /** Skida latinicne dijakritike specificne za bs/sr/hr/mk pismo radi kanonskog poredjenja. */
    private const array STRIP_DIACRITICS = [
        'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
        'Š' => 'S', 'Đ' => 'Dj', 'Č' => 'C', 'Ć' => 'C', 'Ž' => 'Z',
    ];

    public function isCyrillic(string $text): bool
    {
        return (bool) preg_match('/\p{Cyrillic}/u', $text);
    }

    public function toLatin(string $text): string
    {
        return strtr($text, self::CYRILLIC_TO_LATIN);
    }

    /**
     * Kanonski kljuc za poredjenje/indeksiranje bez obzira na pismo ili dijakritike — ne za
     * prikaz korisniku, samo za pretragu (LANGUAGES-I18N.md).
     */
    public function normalize(string $text): string
    {
        $latin = $this->isCyrillic($text) ? $this->toLatin($text) : $text;
        $withoutDiacritics = strtr($latin, self::STRIP_DIACRITICS);

        return mb_strtolower(trim($withoutDiacritics));
    }

    public function equivalent(string $a, string $b): bool
    {
        return $this->normalize($a) === $this->normalize($b);
    }
}

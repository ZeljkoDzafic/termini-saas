<?php

namespace App\Support\Geo;

/** Normalization shared by the seeded `search` column and by queries: lower case, no diacritics, Cyrillic -> Latin. */
final class GeoText
{
    private const CYR = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'ђ' => 'dj', 'е' => 'e', 'ж' => 'z', 'з' => 'z', 'и' => 'i',
        'ј' => 'j', 'к' => 'k', 'л' => 'l', 'љ' => 'lj', 'м' => 'm', 'н' => 'n', 'њ' => 'nj', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'ћ' => 'c', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'c', 'џ' => 'dz', 'ш' => 's',
        // Macedonian extras
        'ѓ' => 'gj', 'ќ' => 'kj', 'ѕ' => 'dz',
    ];

    private const LATIN = [
        'č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ë' => 'e', 'ç' => 'c',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u',
        'ñ' => 'n', 'ł' => 'l', 'ń' => 'n', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
    ];

    /** Search key of a user query or a name: "Čačak" / "Чачак" / "cacak" -> "cacak". */
    public static function key(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, self::CYR);
        $text = strtr($text, self::LATIN);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? '';

        return trim($text);
    }

    /** Alternative key where đ is written as plain d (so "Dakovo" finds "Đakovo"). */
    public static function keyPlainD(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = str_replace(['đ', 'ђ'], 'd', $text);

        return self::key($text);
    }

    /** @return list<string> distinct keys a query may match (đ as dj and as d). */
    public static function queryKeys(string $text): array
    {
        return array_values(array_unique(array_filter([self::key($text), self::keyPlainD($text)], fn ($k) => $k !== '')));
    }

    /** Escape LIKE wildcards. */
    public static function like(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Database;

/**
 * Deljena logika parsiranja PostgreSQL "composite" tekstualnih literala (range i array), koji
 * dijele isto pravilo citiranja: elementi odvojeni zarezom, opciono u dvostrukim navodnicima,
 * sa backslash-escape unutar navodnika. PDO pgsql drajver ove tipove vraca kao sirov tekst —
 * ni range ni array nemaju native PHP reprezentaciju u Laravelu.
 */
final class PostgresLiteralParser
{
    /**
     * Razdvaja sadrzaj literala (bez vanjskih zagrada/vitičastih zagrada) na elemente po zarezu,
     * postujuci navodnike tako da zarez unutar citiranog elementa ne prekida element.
     *
     * @return list<string>
     */
    public static function splitTopLevel(string $content): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;
        $length = strlen($content);

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if ($char === '\\' && $i + 1 < $length) {
                $current .= $char.$content[$i + 1];
                $i++;

                continue;
            }

            if ($char === '"') {
                $inQuotes = ! $inQuotes;
                $current .= $char;

                continue;
            }

            if ($char === ',' && ! $inQuotes) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $char;
        }

        $parts[] = $current;

        return $parts;
    }

    /**
     * Uklanja navodnike/escape sekvence sa jednog elementa. Prazan (necitiran) string se tumaci
     * kao odsustvo vrijednosti — za range granice to je "neograniceno", za NULL literal SQL NULL.
     */
    public static function unquoteElement(string $raw): ?string
    {
        $raw = trim($raw);

        if ($raw === '' || $raw === 'NULL') {
            return null;
        }

        if ($raw[0] !== '"') {
            return $raw;
        }

        $inner = substr($raw, 1, -1);
        $result = '';
        $length = strlen($inner);

        for ($i = 0; $i < $length; $i++) {
            if ($inner[$i] === '\\' && $i + 1 < $length) {
                $result .= $inner[$i + 1];
                $i++;

                continue;
            }

            $result .= $inner[$i];
        }

        return $result;
    }

    /**
     * Citira jedan element za upis u composite literal. Vrijednosti bez specijalnih karaktera
     * ostaju necitirane radi citljivosti; sve ostalo (zarez, navodnik, backslash, zagrade,
     * praznine, doslovni "NULL") se citira i escape-uje.
     */
    public static function quoteElement(?string $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if ($value !== '' && strtoupper($value) !== 'NULL' && preg_match('/^[^\s,"{}()\\\\]+$/', $value) === 1) {
            return $value;
        }

        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"'.$escaped.'"';
    }
}

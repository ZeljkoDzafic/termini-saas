<?php

declare(strict_types=1);

namespace App\Support\Database;

/**
 * Parsira/serijalizuje PostgreSQL range literal oblika `[donja,gornja)` u/iz sirovih
 * (jos nekonvertovanih) tekstualnih granica. Konverziju granica u konkretan tip (CarbonImmutable
 * za tstzrange/daterange) rade pozivajuci castovi — ova klasa poznaje samo sintaksu range
 * literala, ne semantiku sadrzaja.
 */
final class RangeLiteral
{
    /**
     * @return array{startInclusive: bool, start: ?string, end: ?string, endInclusive: bool}
     */
    public static function parse(string $raw): array
    {
        $raw = trim($raw);

        $startInclusive = $raw[0] === '[';
        $endInclusive = $raw[strlen($raw) - 1] === ']';
        $inner = substr($raw, 1, -1);

        $bounds = PostgresLiteralParser::splitTopLevel($inner);
        $start = $bounds[0] ?? '';
        $end = $bounds[1] ?? '';

        return [
            'startInclusive' => $startInclusive,
            'start' => PostgresLiteralParser::unquoteElement($start),
            'end' => PostgresLiteralParser::unquoteElement($end),
            'endInclusive' => $endInclusive,
        ];
    }

    public static function format(bool $startInclusive, ?string $start, ?string $end, bool $endInclusive): string
    {
        $openBracket = $startInclusive ? '[' : '(';
        $closeBracket = $endInclusive ? ']' : ')';

        $startLiteral = $start === null ? '' : PostgresLiteralParser::quoteElement($start);
        $endLiteral = $end === null ? '' : PostgresLiteralParser::quoteElement($end);

        return $openBracket.$startLiteral.','.$endLiteral.$closeBracket;
    }
}

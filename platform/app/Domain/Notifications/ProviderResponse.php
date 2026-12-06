<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Citanje jedne vrijednosti iz dekodiranog JSON odgovora provajdera (`Illuminate\Http\Client\
 * Response::json()` vraca `mixed`). Bez ovoga bi svaki kanal imao istu gomilu `is_array()/isset()`
 * provjera koje PHPStan level max zahtijeva.
 *
 * Namjerno vraca null umjesto da baca: kanal sam odlucuje sta znaci nedostajuce polje (kod
 * Telegrama/Vibera "prihvaceno bez identifikatora" NIJE neuspjeh — poruka je poslata i ponovni
 * pokusaj kroz sljedeci kanal bi znacio duplu poruku pacijentu).
 *
 * Vrijednosti procitane ovom klasom se NIKAD ne loguju osim ako su tehnicki identifikator poruke
 * (AGENTS.md pravilo 7) — tijela odgovora messaging API-ja sadrze primaoca.
 */
final class ProviderResponse
{
    /**
     * @param  list<string|int>  $path
     */
    public static function stringAt(mixed $payload, array $path): ?string
    {
        $value = self::valueAt($payload, $path);

        if (is_string($value)) {
            return $value === '' ? null : $value;
        }

        return is_int($value) ? (string) $value : null;
    }

    /**
     * @param  list<string|int>  $path
     */
    public static function intAt(mixed $payload, array $path): ?int
    {
        $value = self::valueAt($payload, $path);

        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && is_numeric($value) ? (int) $value : null;
    }

    /**
     * Vraca null i kad polje ne postoji I kad nije boolean — pozivalac koji razlikuje ta dva
     * slucaja mora eksplicitno porediti sa `=== false`, ne sa `! ...`.
     *
     * @param  list<string|int>  $path
     */
    public static function boolAt(mixed $payload, array $path): ?bool
    {
        $value = self::valueAt($payload, $path);

        return is_bool($value) ? $value : null;
    }

    /**
     * @param  list<string|int>  $path
     */
    private static function valueAt(mixed $payload, array $path): mixed
    {
        $cursor = $payload;

        foreach ($path as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }
}

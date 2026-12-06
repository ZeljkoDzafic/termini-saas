<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use InvalidArgumentException;

/**
 * Readonly value objekt za geografsku tacku poslanu od strane KLIJENTA (pretraga "blizu mene").
 *
 * ADR-0009 / Ustav §7 — KRITICNO: instanca ove klase koja dolazi iz zahtjeva pretrage
 * (query string) se NIKAD ne persistuje u bazu i NIKAD ne loguje (ni aplikacioni log, ni audit
 * log, ni OpenTelemetry trace atributi). Koristi se iskljucivo unutar SQL upita za jednokratni
 * izracun distance u trenutnom odgovoru (RadiusSearch) i odmah se odbacuje. Svaki novi logging/
 * observability point koji dodirne ovu klasu mora eksplicitno iskljuciti latitude/longitude iz
 * onoga sto zapisuje.
 *
 * Iznimka: App\Domain\Directory\Geocoding\ManualPinCorrection koristi ISTU klasu za koordinatu
 * JAVNE adrese lokacije (ne pacijenta) — ta upotreba se namjerno persistuje, vidi komentar tamo.
 */
final readonly class Coordinates
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException(sprintf('latitude %.6f je van opsega [-90, 90].', $latitude));
        }

        if ($longitude < -180.0 || $longitude > 180.0) {
            throw new InvalidArgumentException(sprintf('longitude %.6f je van opsega [-180, 180].', $longitude));
        }
    }
}

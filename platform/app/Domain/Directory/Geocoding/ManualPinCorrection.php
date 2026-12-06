<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

use App\Domain\Directory\Search\Coordinates;
use App\Enums\GeocodeStatus;
use App\Models\Location;
use Carbon\CarbonImmutable;

/**
 * Rucna korekcija geo pina lokacije (npr. zgrada bez tacne adrese, ulaz sa dvorisne strane —
 * DIRECTORY-GEO.md "Geokodiranje javnih adresa"). Postavlja geocode_status na `manual`, sto
 * GeocodingService trajno postuje i vise ne prepisuje automatskim geokodiranjem.
 *
 * Koristi App\Domain\Directory\Search\Coordinates cisto kao validirani (lat,lng) value objekt —
 * ADR-0009 ("koordinate pacijenta se ne persistuju") se OVDJE NE PRIMJENJUJE: ovo je koordinata
 * JAVNE adrese lokacije koju ordinacija/administrator svjesno postavlja i koja se namjerno
 * persistuje (isto kao i automatski geokodirana koordinata).
 */
final readonly class ManualPinCorrection
{
    public function apply(Location $location, Coordinates $pin): void
    {
        $location->forceFill([
            'latitude' => $pin->latitude,
            'longitude' => $pin->longitude,
            'geocode_status' => GeocodeStatus::Manual,
            'geocoded_at' => CarbonImmutable::now(),
        ])->save();
    }
}

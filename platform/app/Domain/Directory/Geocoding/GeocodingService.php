<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

use App\Enums\GeocodeStatus;
use App\Models\Location;
use Carbon\CarbonImmutable;

/**
 * Geokodira SAMO javne adrese ordinacija (`locations`) — DIRECTORY-GEO.md "Geokodiranje javnih
 * adresa" i ADR-0009. Namjerno prima iskljucivo App\Models\Location: nijedna metoda ovdje ne
 * smije ikad primiti adresu ili koordinate pacijenta (Ustav §7 — najmanja potrebna kolicina
 * podataka; koordinate pacijenta se uopste ne persistuju, pa nema ni "geokodiranja" nad njima).
 *
 * Prelazi geocode_status (schema.sql sekcija 02, App\Enums\GeocodeStatus):
 *   pending -> geocoded (uspjesno)
 *   pending -> failed   (geokoder nije prepoznao adresu)
 *   * -> manual          (iskljucivo preko ManualPinCorrection, nikad preko ove klase)
 *
 * `manual` status se NIKAD ne prepisuje automatskim geokodiranjem (DIRECTORY-GEO.md) — servis
 * to postuje eksplicitnom provjerom prije bilo kakvog upisa.
 */
final readonly class GeocodingService
{
    public function __construct(private GeocoderInterface $geocoder) {}

    /**
     * Pokusava geokodirati lokaciju. Bez efekta ako je status vec `manual` ili ako lokacija
     * nema unesenu adresu (DIRECTORY-GEO.md: "lokacija bez unesene adrese... se ne prikazuje u
     * geo pretrazi niti u rezultatima 'blizu mene', bez obzira na geocode_status" — takva
     * lokacija ostaje u `pending`, sto vec iskljucuje idx_locations_geo partial index).
     */
    public function geocode(Location $location): void
    {
        if ($location->geocode_status === GeocodeStatus::Manual) {
            return;
        }

        if (! $this->hasAddress($location)) {
            return;
        }

        $result = $this->geocoder->geocode(
            $this->addressLine($location),
            $location->city,
            $location->country_code,
        );

        if ($result === null) {
            $location->forceFill(['geocode_status' => GeocodeStatus::Failed])->save();

            return;
        }

        $location->forceFill([
            'latitude' => $result->latitude,
            'longitude' => $result->longitude,
            'geocode_status' => GeocodeStatus::Geocoded,
            'geocoded_at' => CarbonImmutable::now(),
        ])->save();
    }

    /**
     * Poziva se kad se javna adresa lokacije izmijeni (ulica/grad/postanski broj/drzava).
     * Resetuje status na `pending` tako da lokacija ispadne iz geo pretrage dok se ne
     * re-geokodira — osim ako je pin rucno korigovan (`manual`), koji ostaje netaknut.
     */
    public function markAddressChanged(Location $location): void
    {
        if ($location->geocode_status === GeocodeStatus::Manual) {
            return;
        }

        $location->forceFill(['geocode_status' => GeocodeStatus::Pending])->save();
    }

    private function hasAddress(Location $location): bool
    {
        return filled($location->street) && filled($location->city);
    }

    private function addressLine(Location $location): string
    {
        return trim(sprintf(
            '%s, %s %s',
            (string) $location->street,
            (string) $location->postal_code,
            (string) $location->city,
        ));
    }
}

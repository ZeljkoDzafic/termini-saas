<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

/**
 * Geokodira JAVNU adresu ordinacije/lokacije (DIRECTORY-GEO.md "Geokodiranje javnih adresa").
 * Ovaj interfejs NIKAD ne smije primiti adresu pacijenta — GeocodingService ga poziva iskljucivo
 * sa poljima preuzetim iz App\Models\Location (vidi ADR-0009, Ustav §7).
 *
 * Izbor konkretnog provajdera (Nominatim/OpenStreetMap vs. komercijalni geokoder poput Google
 * Maps/HERE/Mapbox) je OTVORENA odluka sa GDPR/subprocessor posljedicama: svaki eksterni
 * geokoder prima adresu ordinacije (poslovni, ne licni podatak) preko mreze do treceg servisa,
 * sto zahtijeva unos u registar subprocessora i provjeru pravnog osnova prije produkcijske
 * upotrebe (vidi `DEPLOYMENT.md` i `docs/architecture/adr/0008-earthdistance-prije-postgis.md`
 * za srodnu odluku o cube/earthdistance vs. eksterni servis). Nominatim (javni OSM servis) je
 * odabran kao MVP default jer nema ugovornog subprocessora, ali ima strogi usage policy
 * (rate limit, obavezan User-Agent) — vidi NominatimGeocoder.
 */
interface GeocoderInterface
{
    /**
     * @param  string  $addressLine  Puna adresna linija (ulica, broj, opcionalno postanski broj).
     * @param  string|null  $city  Grad/opstina, ako je poznat — poboljsava preciznost geokodera.
     * @param  string|null  $countryCode  ISO 3166-1 alpha-2 kod drzave, za suzavanje pretrage.
     * @return GeocodeResult|null Null ako geokoder nije prepoznao adresu (geocode_status = failed).
     */
    public function geocode(string $addressLine, ?string $city, ?string $countryCode): ?GeocodeResult;
}

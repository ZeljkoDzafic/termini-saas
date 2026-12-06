<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

/**
 * Rezultat uspjesnog geokodiranja javne adrese lokacije (DIRECTORY-GEO.md "Geokodiranje javnih
 * adresa"). Namjerno bez ijednog polja koje bi moglo nositi podatak o pacijentu — ovaj DTO
 * putuje isKLJUCIVO kroz GeocodingService koji prima App\Models\Location, nikad adresu pacijenta.
 */
final readonly class GeocodeResult
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

/**
 * Testni/no-op geokoder — nikad ne pravi mrezni poziv. Podrazumijevano simulira "geokoder nije
 * prepoznao adresu" (vraca null, geocode_status ce postati `failed`); testovi koji trebaju
 * uspjesan geocoding proslijede $fixedResult u konstruktoru da dobiju deterministicke
 * koordinate bez zavisnosti od vanjskog servisa.
 */
final readonly class NullGeocoder implements GeocoderInterface
{
    public function __construct(private ?GeocodeResult $fixedResult = null) {}

    public function geocode(string $addressLine, ?string $city, ?string $countryCode): ?GeocodeResult
    {
        return $this->fixedResult;
    }
}

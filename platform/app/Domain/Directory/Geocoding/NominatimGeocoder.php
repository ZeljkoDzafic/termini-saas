<?php

declare(strict_types=1);

namespace App\Domain\Directory\Geocoding;

use Illuminate\Support\Facades\Http;

/**
 * HTTP geokoder preko Nominatim (OpenStreetMap) javnog servisa. Vidi napomenu u
 * GeocoderInterface o GDPR/subprocessor posljedicama izbora provajdera — ovo je MVP default,
 * ne konacna odluka.
 *
 * NIKAD se ne poziva iz testova (docs/agents zahtjev "ne pozivaj ga u testovima") — testovi
 * koriste NullGeocoder. `./dev phpunit` ne smije praviti stvarne mrezne pozive.
 */
final readonly class NominatimGeocoder implements GeocoderInterface
{
    public function __construct(
        private string $baseUrl = 'https://nominatim.openstreetmap.org',
        // Nominatim usage policy zahtijeva prepoznatljiv User-Agent sa kontakt informacijom.
        private string $userAgent = 'DentalHub/1.0 (contact: platform@dentalhub.example)',
    ) {}

    public function geocode(string $addressLine, ?string $city, ?string $countryCode): ?GeocodeResult
    {
        $query = trim($addressLine.($city !== null ? ', '.$city : ''));

        $response = Http::withHeaders(['User-Agent' => $this->userAgent])
            ->get($this->baseUrl.'/search', array_filter([
                'q' => $query,
                'countrycodes' => $countryCode !== null ? strtolower($countryCode) : null,
                'format' => 'jsonv2',
                'limit' => 1,
            ]));

        if ($response->failed()) {
            return null;
        }

        /** @var list<array{lat?: string, lon?: string}> $results */
        $results = $response->json() ?? [];

        if ($results === [] || ! isset($results[0]['lat'], $results[0]['lon'])) {
            return null;
        }

        return new GeocodeResult(
            latitude: (float) $results[0]['lat'],
            longitude: (float) $results[0]['lon'],
        );
    }
}

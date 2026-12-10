<?php

declare(strict_types=1);

namespace App\Support\Seo;

/**
 * Structured data (schema.org `LocalBusiness`, JSON-LD) za javni profil biznisa (spec 004 X25). Izvor je ISKLJUCIVO
 * projekcija javnog profila (PublicProfileService): naziv, adresa, javni pin lokacije, radno vrijeme, objavljene ocjene i
 * slike. Nikad ime osoblja ni klijenta, nikad komentari recenzija, interne napomene ni telefon klijenta.
 */
final class LocalBusinessJsonLd
{
    /** weekday u bazi: 0 = nedjelja ... 6 = subota (kao Carbon dayOfWeek). */
    private const array DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public static function for(array $profile, string $url): array
    {
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => self::text($profile['street'] ?? null),
            'addressLocality' => self::text($profile['city'] ?? null),
            'postalCode' => self::text($profile['postal_code'] ?? null),
            'addressCountry' => self::text($profile['country_code'] ?? null),
        ], static fn (mixed $v): bool => $v !== null);

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => self::text($profile['name'] ?? null) ?? '',
            'url' => $url,
            'address' => $address,
        ];

        $image = self::text($profile['cover_url'] ?? null) ?? self::text($profile['logo_url'] ?? null);

        if ($image !== null) {
            $data['image'] = $image;
        }

        if (is_float($profile['latitude'] ?? null) && is_float($profile['longitude'] ?? null)) {
            $data['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $profile['latitude'], 'longitude' => $profile['longitude']];
        }

        $hours = [];

        foreach (is_array($profile['opening_hours'] ?? null) ? $profile['opening_hours'] : [] as $row) {
            $weekday = is_array($row) && is_int($row['weekday'] ?? null) ? $row['weekday'] : null;

            if (is_array($row) && $weekday !== null && isset(self::DAYS[$weekday]) && is_string($row['opens_at'] ?? null) && is_string($row['closes_at'] ?? null)) {
                $hours[] = [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => self::DAYS[$weekday],
                    'opens' => substr($row['opens_at'], 0, 5),
                    'closes' => substr($row['closes_at'], 0, 5),
                ];
            }
        }

        if ($hours !== []) {
            $data['openingHoursSpecification'] = $hours;
        }

        $reviews = is_array($profile['reviews'] ?? null) ? $profile['reviews'] : [];

        $count = is_int($reviews['count'] ?? null) ? $reviews['count'] : 0;
        $average = is_int($reviews['average'] ?? null) || is_float($reviews['average'] ?? null) ? (float) $reviews['average'] : 0.0;

        if ($count > 0) {
            $data['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $average,
                'reviewCount' => $count,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        return $data;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

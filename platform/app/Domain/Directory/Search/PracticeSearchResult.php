<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

/**
 * Jedan red rezultata javne pretrage. Sadrzi ISKLJUCIVO javne, ne-klinicke podatke
 * (DIRECTORY-GEO.md "Javni profil ordinacije/lokacije", Ustav §7).
 */
final readonly class PracticeSearchResult
{
    /**
     * @param  list<string>  $languageCodes  Jezici dostupni na lokaciji (badge na kartici rezultata).
     */
    public function __construct(
        public string $locationId,
        public string $name,
        public ?string $publicSlug,
        public ?string $city,
        public ?float $distanceKm,
        public float $ratingAverage,
        public int $reviewsCount,
        public bool $acceptingNewPatients,
        public bool $emergencyCapable,
        public bool $openNow,
        public array $languageCodes,
        public bool $sponsored,
        public ?string $sponsoredDisclosureLabel,
    ) {}
}

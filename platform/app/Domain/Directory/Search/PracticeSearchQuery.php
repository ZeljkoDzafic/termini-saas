<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use InvalidArgumentException;

/**
 * Readonly DTO filtera javne pretrage direktorijuma (DIRECTORY-GEO.md "Pretraga").
 *
 * `coordinates` XOR `city`: geolokacija nije obavezna — rucni unos grada je "obavezna
 * alternativa, ne fallback drugog reda" (`spec.md` US-10, DIRECTORY-GEO.md "Pristupacnost"),
 * pa DTO zahtijeva bar jedno od to dvoje da bi pretraga uopste imala prostorni okvir.
 */
final readonly class PracticeSearchQuery
{
    public ?Coordinates $coordinates;

    public ?string $city;

    public float $radiusKm;

    public ?string $service;

    public ?string $language;

    public ?bool $openNow;

    public ?bool $acceptingNewPatients;

    public ?float $priceMin;

    public ?float $priceMax;

    /** Kljuc vgradjenog preseta djelatnosti (organizations.activity_keys), npr. `salon`; null = sve. */
    public ?string $activity;

    public PracticeSearchSort $sort;

    public int $page;

    public int $perPage;

    public function __construct(
        ?Coordinates $coordinates = null,
        ?string $city = null,
        float $radiusKm = RadiusSearch::DEFAULT_RADIUS_KM,
        ?string $service = null,
        ?string $language = null,
        ?bool $openNow = null,
        ?bool $acceptingNewPatients = null,
        ?float $priceMin = null,
        ?float $priceMax = null,
        PracticeSearchSort $sort = PracticeSearchSort::Relevance,
        int $page = 1,
        int $perPage = 20,
        ?string $activity = null,
    ) {
        if ($coordinates === null && ($city === null || trim($city) === '')) {
            throw new InvalidArgumentException(
                'Potrebne su koordinate ILI grad (DIRECTORY-GEO.md "Pretraga": grad je obavezna alternativa geolokaciji).'
            );
        }

        $this->coordinates = $coordinates;
        $this->city = $city;
        // Radijus se uvijek zaokruzi u dozvoljeni opseg da se sprijeci skeniranje cijele baze
        // lokacija (DIRECTORY-GEO.md "Pretraga"), cak i ako pozivalac posalje neispravnu vrijednost.
        $this->radiusKm = RadiusSearch::clampRadiusKm($radiusKm);
        $this->service = $service;
        $this->language = $language;
        $this->openNow = $openNow;
        $this->acceptingNewPatients = $acceptingNewPatients;
        $this->priceMin = $priceMin;
        $this->priceMax = $priceMax;
        $this->activity = $activity !== null && preg_match('/^[a-z][a-z0-9_]{1,39}$/', $activity) === 1 ? $activity : null;
        $this->sort = $sort;
        $this->page = max(1, $page);
        $this->perPage = min(max(1, $perPage), 100);
    }
}

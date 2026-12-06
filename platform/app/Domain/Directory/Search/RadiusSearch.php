<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use Illuminate\Database\Query\Builder;

/**
 * Radijus pretraga preko PostgreSQL `cube`/`earthdistance` ekstenzija (ADR-0008), nad GiST
 * indeksom `idx_locations_geo` (db/schema.sql sekcija 12):
 *
 *   CREATE INDEX idx_locations_geo ON locations
 *     USING gist (ll_to_earth(latitude::float8, longitude::float8))
 *     WHERE public_listed AND geocode_status = 'geocoded';
 *
 * `earth_box(ll_to_earth(lat,lng), radius_m) @> ll_to_earth(...)` je predikat koji planer moze
 * zadovoljiti preko GiST indeksa (brzo suzavanje na bounding box); tacan `earth_distance(...) <=
 * radius_m` filter iznad toga eliminise laznu-pozitivnu "coskastu" razliku izmedju kvadratnog
 * bounding box-a i stvarnog kruga. Oba predikata se moraju koristiti zajedno (samo earth_box bi
 * vratio i tacke van kruga u uglovima bounding box-a).
 *
 * Kolone latitude/longitude su `numeric(9,6)` — eksplicitni `::float8` cast je nuzan jer
 * numeric->float8 nije implicitni cast u razresavanju argumenata funkcije (isti komentar kao u
 * schema.sql sekcija 12), a mora se poklapati sa izrazom u definiciji indeksa da bi planer
 * prepoznao da je isti izraz.
 */
final readonly class RadiusSearch
{
    public const int DEFAULT_RADIUS_KM = 10;

    /** Sprjecava skeniranje cijele baze lokacija (DIRECTORY-GEO.md "Pretraga"). */
    public const int MAX_RADIUS_KM = 100;

    public static function clampRadiusKm(float $radiusKm): float
    {
        return min(max($radiusKm, 0.1), self::MAX_RADIUS_KM);
    }

    /**
     * SQL fragment + bindings za GiST-friendly bounding box predikat.
     *
     * @return array{sql: string, bindings: list<float>}
     */
    public function boundingBoxPredicate(Coordinates $origin, float $radiusKm, string $tableAlias = 'locations'): array
    {
        $radiusMeters = self::clampRadiusKm($radiusKm) * 1000;

        return [
            'sql' => sprintf(
                'earth_box(ll_to_earth(?, ?), ?) @> ll_to_earth(%1$s.latitude::float8, %1$s.longitude::float8)',
                $tableAlias,
            ),
            'bindings' => [$origin->latitude, $origin->longitude, $radiusMeters],
        ];
    }

    /**
     * SQL fragment + bindings za tacan filter po distanci (u metrima).
     *
     * @return array{sql: string, bindings: list<float>}
     */
    public function exactDistancePredicate(Coordinates $origin, float $radiusKm, string $tableAlias = 'locations'): array
    {
        $radiusMeters = self::clampRadiusKm($radiusKm) * 1000;

        return [
            'sql' => sprintf(
                'earth_distance(ll_to_earth(?, ?), ll_to_earth(%1$s.latitude::float8, %1$s.longitude::float8)) <= ?',
                $tableAlias,
            ),
            'bindings' => [$origin->latitude, $origin->longitude, $radiusMeters],
        ];
    }

    /**
     * SQL izraz + bindings koji vraca distancu u KILOMETRIMA (earth_distance vraca metre).
     *
     * @return array{sql: string, bindings: list<float>}
     */
    public function distanceKmExpression(Coordinates $origin, string $tableAlias = 'locations'): array
    {
        return [
            'sql' => sprintf(
                'earth_distance(ll_to_earth(?, ?), ll_to_earth(%1$s.latitude::float8, %1$s.longitude::float8)) / 1000.0',
                $tableAlias,
            ),
            'bindings' => [$origin->latitude, $origin->longitude],
        ];
    }

    /**
     * Prijavljuje sve predikate/select na Illuminate query builder — koristi se direktno u
     * testovima (GeoDistanceTest) i moze se koristiti nad `locations` tabelom van
     * PracticeSearchService, koji za slozeniji upit sa vise joinova gradi SQL rucno preko
     * fragmenata iznad.
     */
    public function apply(Builder $query, Coordinates $origin, float $radiusKm, string $tableAlias = 'locations'): Builder
    {
        $box = $this->boundingBoxPredicate($origin, $radiusKm, $tableAlias);
        $exact = $this->exactDistancePredicate($origin, $radiusKm, $tableAlias);
        $distance = $this->distanceKmExpression($origin, $tableAlias);

        $query->selectRaw($distance['sql'].' AS distance_km', $distance['bindings']);
        $query->whereRaw($box['sql'], $box['bindings']);
        $query->whereRaw($exact['sql'], $exact['bindings']);

        return $query;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Domain\Directory\Languages\Transliterator;
use App\Models\Location;
use Illuminate\Support\Facades\DB;

/**
 * Izvrsava javnu pretragu direktorijuma (DIRECTORY-GEO.md "Pretraga", `spec.md` US-09/US-10).
 *
 * USTAVNO PRAVILO (Ustav §7, `spec.md` US-09 acceptance "ranking ne koristi osjetljive
 * zdravstvene podatke", DENTIST-PROFILES.md "Povjerenje i ranking"): upit ispod NAMJERNO
 * dodiruje samo `locations`, `location_opening_hours` (samo EXISTS provjera), `location_languages`,
 * `location_closures` (preko OpenNowResolver), `services`, `price_items`, `provider_engagements`
 * (samo agregatni EXISTS "prima nove pacijente", nikad pojedinacni podaci pacijenta),
 * `sponsored_campaigns` i `reviews`/`appointments` (SAMO za mapiranje recenzija na lokaciju i
 * agregatnu ocjenu — appointments je scheduling tabela, ne klinicka; nijedna klinicka tabela
 * (`encounters`, `clinical_notes`, `conditions`, `observations`, `medications`, `procedures`,
 * `tooth_events`, `treatment_plans`, `allergies`, `triage_assessments`) se NIGDJE ne referencira).
 *
 * `withoutTenantScope()` je ovdje namjeran i ispravan: javni direktorijum je po definiciji
 * cross-tenant (pretrazuje SVE ordinacije), anonimni posjetilac nikad nema TenantContext.
 *
 * @phpstan-type PracticeSearchRow object{
 *     location_id: string,
 *     name: string,
 *     public_slug: string|null,
 *     city: string|null,
 *     timezone: string,
 *     distance_km: float|null,
 *     rating_avg: string,
 *     reviews_count: int,
 *     languages_csv: string,
 *     sponsored_disclosure_label: string|null,
 *     accepting_new_patients: bool,
 * }
 */
final readonly class PracticeSearchService
{
    public function __construct(
        private OpenNowResolver $openNowResolver,
        private DirectoryCache $cache,
        private RadiusSearch $radiusSearch = new RadiusSearch,
        private Transliterator $transliterator = new Transliterator,
    ) {}

    public function search(PracticeSearchQuery $query): PracticeSearchResultPage
    {
        return $this->cache->remember($query, fn (): PracticeSearchResultPage => $this->execute($query));
    }

    private function execute(PracticeSearchQuery $query): PracticeSearchResultPage
    {
        [$sql, $bindings] = $this->buildSql($query);

        /** @var list<PracticeSearchRow> $rows */
        $rows = DB::select($sql, $bindings);

        $results = array_map(fn (object $row): PracticeSearchResult => $this->toResult($row), $rows);

        if ($query->openNow === true) {
            $results = array_values(array_filter($results, static fn (PracticeSearchResult $r): bool => $r->openNow));
        } elseif ($query->openNow === false) {
            $results = array_values(array_filter($results, static fn (PracticeSearchResult $r): bool => ! $r->openNow));
        }

        $results = $this->sort($results, $query);

        $total = count($results);
        $offset = ($query->page - 1) * $query->perPage;
        $page = array_slice($results, $offset, $query->perPage);

        return new PracticeSearchResultPage($page, $total, $query->page, $query->perPage);
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function buildSql(PracticeSearchQuery $query): array
    {
        // Bindingi se moraju predati u redoslijedu u kojem se `?` pojavljuju u FINALNOM SQL-u.
        // Izraz za distancu stoji u SELECT listi, dakle PRIJE svih WHERE predikata, pa se njegovi
        // bindingi drze odvojeno i dodaju na pocetak. Da su samo pripojeni na kraj, PostgreSQL bi
        // ih vezao na pogresne pozicije (ili prijavio nesklad u broju parametara).
        $selectBindings = [];
        $bindings = [];
        $wheres = [
            'l.public_listed = true',
            // DIRECTORY-GEO.md: "lokacija bez radnog vremena se ne vraca" u geo pretrazi.
            'EXISTS (SELECT 1 FROM location_opening_hours oh WHERE oh.location_id = l.id)',
        ];

        $distanceSelect = 'NULL::numeric AS distance_km';

        if ($query->coordinates !== null) {
            // DIRECTORY-GEO.md: "lokacija bez geokodirane adrese... se ne prikazuje u geo
            // pretrazi" — jedino geocode_status = 'geocoded' (ne 'manual') ulazi u radijus
            // pretragu preko koordinata, sto se poklapa sa uslovom partial indeksa idx_locations_geo.
            $wheres[] = "l.geocode_status = 'geocoded'";

            $box = $this->radiusSearch->boundingBoxPredicate($query->coordinates, $query->radiusKm, 'l');
            $exact = $this->radiusSearch->exactDistancePredicate($query->coordinates, $query->radiusKm, 'l');
            $distance = $this->radiusSearch->distanceKmExpression($query->coordinates, 'l');

            $wheres[] = $box['sql'];
            array_push($bindings, ...$box['bindings']);
            $wheres[] = $exact['sql'];
            array_push($bindings, ...$exact['bindings']);

            $distanceSelect = $distance['sql'].' AS distance_km';
            $selectBindings = $distance['bindings'];
        } elseif ($query->city !== null) {
            // Pretraga bez koordinata (rucni unos grada) — DIRECTORY-GEO.md "Pristupacnost":
            // ovo je OBAVEZNA alternativa, ne fallback drugog reda. distance_km ostaje NULL,
            // nikad 0 — nula bi lazno signalizirala "tacno na toj adresi" (docs/TESTING.md).
            //
            // LANGUAGES-I18N.md "Transliteracija za pretragu": "Бања Лука" i "Banja Luka"
            // moraju vratiti isti rezultat. Nazivi gradova se u ovoj bazi cuvaju u latinici, pa
            // se cirilicni unos normalizuje u latinicu PRIJE ILIKE poredjenja.
            $cityTerm = $this->transliterator->isCyrillic($query->city)
                ? $this->transliterator->toLatin($query->city)
                : $query->city;

            $wheres[] = 'l.city ILIKE ?';
            $bindings[] = trim($cityTerm);
        }

        if ($query->language !== null) {
            $wheres[] = 'EXISTS (SELECT 1 FROM location_languages ll WHERE ll.location_id = l.id AND ll.language_code = ?)';
            $bindings[] = $query->language;
        }

        if ($query->service !== null) {
            $wheres[] = 'EXISTS (SELECT 1 FROM services s WHERE s.organization_id = l.organization_id AND s.public = true AND s.name ILIKE ?)';
            $bindings[] = '%'.$query->service.'%';
        }

        if ($query->activity !== null) {
            // Djelatnost iz preseta (organizations.activity_keys): javna kolona, bez tenant konteksta.
            $wheres[] = 'EXISTS (SELECT 1 FROM organizations o WHERE o.id = l.organization_id AND ? = ANY (o.activity_keys))';
            $bindings[] = $query->activity;
        }

        if ($query->acceptingNewPatients === true) {
            $wheres[] = 'EXISTS (SELECT 1 FROM provider_engagements pe WHERE pe.location_id = l.id AND pe.accepting_new_patients = true AND pe.booking_enabled = true)';
        }

        if ($query->priceMin !== null) {
            $wheres[] = 'EXISTS (SELECT 1 FROM price_items pi JOIN services s2 ON s2.id = pi.service_id WHERE s2.organization_id = l.organization_id AND pi.active = true AND (pi.amount_max IS NULL OR pi.amount_max >= ?))';
            $bindings[] = $query->priceMin;
        }

        if ($query->priceMax !== null) {
            $wheres[] = 'EXISTS (SELECT 1 FROM price_items pi JOIN services s3 ON s3.id = pi.service_id WHERE s3.organization_id = l.organization_id AND pi.active = true AND (pi.amount_min IS NULL OR pi.amount_min <= ?))';
            $bindings[] = $query->priceMax;
        }

        $sql = <<<SQL
            SELECT
                l.id AS location_id,
                l.name,
                l.public_slug,
                l.city,
                l.timezone,
                {$distanceSelect},
                COALESCE(r.rating_avg, 0) AS rating_avg,
                COALESCE(r.reviews_count, 0) AS reviews_count,
                COALESCE(langs.codes_csv, '') AS languages_csv,
                sc.disclosure_label AS sponsored_disclosure_label,
                EXISTS (
                    SELECT 1 FROM provider_engagements pe2
                    WHERE pe2.location_id = l.id AND pe2.accepting_new_patients = true AND pe2.booking_enabled = true
                ) AS accepting_new_patients
            FROM locations l
            LEFT JOIN LATERAL (
                SELECT AVG(rv.rating)::numeric(3,2) AS rating_avg, COUNT(*) AS reviews_count
                FROM reviews rv
                JOIN appointments ap ON ap.id = rv.appointment_id
                WHERE ap.location_id = l.id AND rv.status = 'published'
            ) r ON true
            LEFT JOIN LATERAL (
                SELECT array_to_string(array_agg(ll2.language_code), ',') AS codes_csv
                FROM location_languages ll2
                WHERE ll2.location_id = l.id
            ) langs ON true
            LEFT JOIN LATERAL (
                SELECT sca.disclosure_label
                FROM sponsored_campaigns sca
                WHERE sca.location_id = l.id AND sca.active = true AND sca.period @> now()
                ORDER BY sca.created_at DESC
                LIMIT 1
            ) sc ON true
            WHERE {$this->wheresToSql($wheres)}
            SQL;

        return [$sql, [...$selectBindings, ...$bindings]];
    }

    /**
     * @param  list<string>  $wheres
     */
    private function wheresToSql(array $wheres): string
    {
        return implode(' AND ', $wheres);
    }

    /**
     * @param  PracticeSearchRow  $row
     */
    private function toResult(object $row): PracticeSearchResult
    {
        $languageCodes = $row->languages_csv === '' ? [] : explode(',', (string) $row->languages_csv);

        $locationStub = new Location;
        $locationStub->id = $row->location_id;
        $locationStub->timezone = $row->timezone;

        return new PracticeSearchResult(
            locationId: (string) $row->location_id,
            name: (string) $row->name,
            publicSlug: $row->public_slug !== null ? (string) $row->public_slug : null,
            city: $row->city !== null ? (string) $row->city : null,
            distanceKm: $row->distance_km !== null ? round((float) $row->distance_km, 2) : null,
            ratingAverage: (float) $row->rating_avg,
            reviewsCount: (int) $row->reviews_count,
            acceptingNewPatients: (bool) $row->accepting_new_patients,
            openNow: $this->openNowResolver->isOpenNow($locationStub),
            languageCodes: $languageCodes,
            sponsored: $row->sponsored_disclosure_label !== null,
            sponsoredDisclosureLabel: $row->sponsored_disclosure_label !== null ? (string) $row->sponsored_disclosure_label : null,
        );
    }

    /**
     * @param  list<PracticeSearchResult>  $results
     * @return list<PracticeSearchResult>
     */
    private function sort(array $results, PracticeSearchQuery $query): array
    {
        $results = match ($query->sort) {
            PracticeSearchSort::Distance => $this->sortByDistance($results),
            PracticeSearchSort::Rating => $this->sortByRating($results),
            // "Relevantnost" (default) — DENTIST-PROFILES.md "Povjerenje i ranking": smije
            // koristiti distancu, ocjenu/broj recenzija, prijem novih pacijenata i kompletnost
            // profila; NIKAD zdravstvene podatke ni obim kliničkog rada. `languageCodes` ovdje
            // NAMJERNO nije dio skora (ADR-0012, LANGUAGES-I18N.md "jezik je filter, nikad
            // placeni boost") — jezik samo filtrira prije nego sto se stigne do ranga.
            PracticeSearchSort::Relevance => $this->sortByRelevance($results),
        };

        return $results;
    }

    /**
     * @param  list<PracticeSearchResult>  $results
     * @return list<PracticeSearchResult>
     */
    private function sortByDistance(array $results): array
    {
        usort($results, static function (PracticeSearchResult $a, PracticeSearchResult $b): int {
            if ($a->distanceKm === null && $b->distanceKm === null) {
                return 0;
            }

            if ($a->distanceKm === null) {
                return 1;
            }

            if ($b->distanceKm === null) {
                return -1;
            }

            return $a->distanceKm <=> $b->distanceKm;
        });

        return $results;
    }

    /**
     * @param  list<PracticeSearchResult>  $results
     * @return list<PracticeSearchResult>
     */
    private function sortByRating(array $results): array
    {
        usort($results, static fn (PracticeSearchResult $a, PracticeSearchResult $b): int => $b->ratingAverage <=> $a->ratingAverage);

        return $results;
    }

    /**
     * @param  list<PracticeSearchResult>  $results
     * @return list<PracticeSearchResult>
     */
    private function sortByRelevance(array $results): array
    {
        usort($results, function (PracticeSearchResult $a, PracticeSearchResult $b): int {
            return $this->relevanceScore($b) <=> $this->relevanceScore($a);
        });

        return $results;
    }

    private function relevanceScore(PracticeSearchResult $result): float
    {
        // Sastoji se ISKLJUCIVO od: blizine, verifikovane ocjene/broja recenzija i prijema
        // novih pacijenata (DENTIST-PROFILES.md "Povjerenje i ranking", DIRECTORY-GEO.md
        // "Ranking") — bez ijednog zdravstvenog/klinickog signala.
        $distanceScore = $result->distanceKm !== null ? max(0.0, 1.0 - min($result->distanceKm, 100.0) / 100.0) : 0.5;
        $ratingScore = $result->ratingAverage / 5.0;
        $reviewsScore = min($result->reviewsCount, 50) / 50.0;
        $acceptingScore = $result->acceptingNewPatients ? 1.0 : 0.0;

        return ($distanceScore * 0.4) + ($ratingScore * 0.3) + ($reviewsScore * 0.15) + ($acceptingScore * 0.15);
    }
}

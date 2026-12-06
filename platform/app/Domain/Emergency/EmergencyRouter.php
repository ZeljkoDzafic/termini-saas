<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\RadiusSearch;
use App\Events\EmergencyRoutingServed;
use App\Models\EmergencyRoutingLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ustav §1 / EMERGENCY-CARE.md "Redoslijed prikaza" i "Kad nema dezurne ordinacije u radijusu" —
 * najosjetljiviji dio ovog zadatka. Tri nepromjenjiva pravila koja ovaj router garantuje:
 *
 *   1. Odgovor UVIJEK nosi $emergencyNotice i $emergencyPhonePublic, cak i kad nema nijedne
 *      dezurne ordinacije — vidi EmergencyResponse.
 *   2. Odgovor NIKAD nije prazan ekran: radijus se koracno siri (10 -> 25 -> 50 -> 100 km); ako i
 *      na najvecem radijusu nema rezultata, vraca se prazna lista lokacija ALI i dalje sa notice +
 *      javnim brojem (nikad throw, nikad null response).
 *   3. Svako rutiranje se loguje u `emergency_routing_logs` BEZ patient_identity_id i BEZ
 *      koordinata (ADR-0009) — model EmergencyRoutingLog nema te kolone/atribute uopste, sto je
 *      strukturna (ne samo disciplinska) garancija da se ne mogu slucajno upisati.
 *
 * Telefon (koordinate/pretraga) dolazi PRIJE bilo kakvog booking koraka — ova klasa namjerno ne
 * nudi nikakvu booking metodu; pozivalac (kontroler, van dosega ovog zadatka) prikazuje
 * emergencyPhonePublic/emergencyNotice PRIJE nego uopste pozove SlotFinder/EmergencyReserveService.
 */
final class EmergencyRouter
{
    /** @var list<float> EMERGENCY-CARE.md "Kad nema dezurne ordinacije": 10 -> 25 -> 50 -> 100 km. */
    private const array RADIUS_STEPS_KM = [10.0, 25.0, 50.0, 100.0];

    public const string EMERGENCY_NOTICE = 'Platforma nije zamjena za hitnu medicinsku službu. Kod stanja koja ugrožavaju život ili disajni put odmah pozovite hitnu pomoć.';

    public function __construct(
        private readonly string $emergencyPhonePublic = '124',
        private readonly RadiusSearch $radiusSearch = new RadiusSearch,
    ) {}

    /**
     * Javni broj hitne pomoći koji ovaj router koristi kao krajnju sigurnosnu mrežu (vidi
     * klasin docblock, pravilo #1). Namjerno bez ijedne dodatne odluke — samo čitanje već
     * konstruisane vrijednosti; koristi HTTP sloj (kontroler) kad treba prikazati telefon PRIJE
     * nego što je pozvana bilo kakva pretraga (npr. korisnik tek otvorio hitnu stranicu bez GPS-a
     * i bez unesenog grada, Ustav §8).
     */
    public function emergencyPhonePublic(): string
    {
        return $this->emergencyPhonePublic;
    }

    public function route(
        Coordinates $origin,
        bool $redFlag,
        ?string $language = null,
        ?CarbonImmutable $atUtc = null,
    ): EmergencyResponse {
        $atUtc ??= CarbonImmutable::now('UTC');

        foreach (self::RADIUS_STEPS_KM as $index => $radiusKm) {
            $locations = $this->nearbyDutyLocations($origin, $radiusKm, $atUtc, $language);

            if ($locations !== []) {
                $expanded = $index > 0 ? $radiusKm : null;

                $this->log($radiusKm, count($locations), $redFlag, $locations[0]->locationId, $language);

                return new EmergencyResponse(
                    emergencyNotice: self::EMERGENCY_NOTICE,
                    emergencyPhonePublic: $this->emergencyPhonePublic,
                    locations: $locations,
                    radiusExpandedToKm: $expanded,
                );
            }
        }

        // Pravilo #2: cak i bez ijedne dezurne ordinacije u najsirem radijusu, odgovor NIKAD nije
        // prazan ekran bez daljeg puta — notice i javni broj ostaju, uz eksplicitnu naznaku da je
        // pretraga proslirena do maksimuma bez rezultata.
        $maxRadius = self::RADIUS_STEPS_KM[count(self::RADIUS_STEPS_KM) - 1];
        $this->log($maxRadius, 0, $redFlag, null, $language);

        return new EmergencyResponse(
            emergencyNotice: self::EMERGENCY_NOTICE,
            emergencyPhonePublic: $this->emergencyPhonePublic,
            locations: [],
            radiusExpandedToKm: $maxRadius,
        );
    }

    /**
     * @return list<EmergencyDutyLocation>
     */
    private function nearbyDutyLocations(Coordinates $origin, float $radiusKm, CarbonImmutable $atUtc, ?string $language): array
    {
        $distance = $this->radiusSearch->distanceKmExpression($origin, 'l');
        $box = $this->radiusSearch->boundingBoxPredicate($origin, $radiusKm, 'l');
        $exact = $this->radiusSearch->exactDistancePredicate($origin, $radiusKm, 'l');

        $wheres = [
            'l.public_listed = true',
            "l.geocode_status = 'geocoded'",
            'l.emergency_capable = true',
            $box['sql'],
            $exact['sql'],
        ];

        // Bindingi u redoslijedu pojavljivanja `?` u finalnom SQL-u: SELECT (distance) -> JOIN
        // (atUtc) -> WHERE (box, exact, [language]).
        $bindings = [...$distance['bindings'], $atUtc->toIso8601String(), ...$box['bindings'], ...$exact['bindings']];

        if ($language !== null) {
            $wheres[] = 'EXISTS (SELECT 1 FROM location_languages ll WHERE ll.location_id = l.id AND ll.language_code = ?)';
            $bindings[] = $language;
        }

        $wheresSql = implode(' AND ', $wheres);

        $sql = <<<SQL
            SELECT
                l.id AS location_id,
                l.name AS name,
                COALESCE(eds.contact_phone, l.emergency_phone) AS phone,
                upper(eds.slot) AS duty_until,
                eds.walk_in_only AS walk_in_only,
                {$distance['sql']} AS distance_km
            FROM locations l
            JOIN emergency_duty_shifts eds
                ON eds.location_id = l.id
                AND eds.published = true
                AND eds.slot @> ?::timestamptz
            WHERE {$wheresSql}
            ORDER BY distance_km ASC
            SQL;

        /** @var list<object{location_id: string, name: string, phone: ?string, duty_until: string, walk_in_only: bool, distance_km: float}> $rows */
        $rows = DB::select($sql, $bindings);

        return array_map(
            static fn (object $row): EmergencyDutyLocation => new EmergencyDutyLocation(
                locationId: (string) $row->location_id,
                name: (string) $row->name,
                phone: $row->phone !== null ? (string) $row->phone : null,
                // distance_km je uvijek u SELECT listi (nije iz LEFT JOIN-a), pa nikad nije null
                // — PHPStan to i potvrdjuje (shape iznad ga vec deklarise kao float, ne float|null).
                distanceKm: round($row->distance_km, 2),
                dutyUntil: CarbonImmutable::parse((string) $row->duty_until),
                walkInOnly: (bool) $row->walk_in_only,
            ),
            $rows,
        );
    }

    /**
     * EMERGENCY-CARE.md "Audit" / ADR-0009: bez patient_identity_id i bez koordinata — model
     * EmergencyRoutingLog namjerno nema te kolone (strukturna garancija, ne samo disciplina).
     */
    private function log(float $radiusKm, int $resultsCount, bool $redFlag, ?string $servedLocationId, ?string $language): void
    {
        EmergencyRoutingLog::create([
            'occurred_at' => CarbonImmutable::now(),
            'requested_language' => $language,
            'radius_km' => $radiusKm,
            'results_count' => $resultsCount,
            'served_location_id' => $servedLocationId,
            'red_flag' => $redFlag,
            'outcome' => $resultsCount > 0 ? 'served' : 'no_results_public_number',
            'context' => [],
        ]);

        event(new EmergencyRoutingServed($redFlag, $radiusKm, $resultsCount, $servedLocationId));
    }
}

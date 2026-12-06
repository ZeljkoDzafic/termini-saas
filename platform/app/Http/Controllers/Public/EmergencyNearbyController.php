<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Directory\Languages\Transliterator;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\EmergencyDutyLocation;
use App\Domain\Emergency\EmergencyResponse;
use App\Domain\Emergency\EmergencyRouter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * T902/T903 (`contracts/openapi.yaml` "/public/emergency/nearby", EMERGENCY-CARE.md
 * "Redoslijed prikaza"): tanak HTTP omotac oko EmergencyRouter — cijela poslovna logika (koraćno
 * širenje radijusa, fallback na javni broj, iskljucivanje nepublikovanih smjena, audit bez
 * PII/koordinata) je vec izgradjena i testirana u EmergencyRouterTest; ovaj kontroler namjerno NE
 * ponavlja nijedno od tih pravila, nego samo:
 *
 *   1. cita koordinate ILI grad iz query stringa (Ustav §8 / DIRECTORY-GEO.md "Pristupacnost":
 *      GPS ne smije biti jedini ulaz — rucni unos grada je obavezna alternativa, isti princip
 *      kao T803). Grad se razrjesava u priblizne koordinate preko vec geokodiranih javnih
 *      lokacija u tom gradu (nema posebnog city->coordinate geokodera u ovom repou), sto je
 *      dovoljno da EmergencyRouter centrira svoju vec testiranu koracnu pretragu radijusa;
 *   2. kad NI koordinate NI prepoznat grad ne postoje (npr. korisnik tek otvorio stranicu bez
 *      GPS dozvole i bez unesenog grada), vraca telefon+upozorenje BEZ ikakvog upita nad bazom —
 *      Ustav §8 zahtijeva da telefon bude vidljiv ODMAH, ne tek nakon unosa lokacije;
 *   3. mapira EmergencyResponse/EmergencyDutyLocation DTO-e (Domain/Emergency) na JSON oblik iz
 *      `contracts/openapi.yaml` (EmergencyResponse/EmergencyOption sheme), uz sitno obogacivanje
 *      (public_slug, jezici lokacije) preko istog obrasca "sirovi SQL, bez tenant scope-a" kao
 *      PracticeSearchService — javni direktorijum je po definiciji cross-tenant.
 *
 * `radius_km` iz ugovora je namjerno neiskorišten: koracni radijus (10/25/50/100 km) je
 * ustavna sigurnosna mreza (EMERGENCY-CARE.md "Kad nema dezurne ordinacije u radijusu") koju
 * EmergencyRouter fiksira, ne klijent.
 *
 * Bez auth/tenant middleware-a — hitni kontakt mora biti dostupan bez prijave, bez izuzetka.
 */
final class EmergencyNearbyController extends Controller
{
    public function __construct(
        private readonly EmergencyRouter $router,
        private readonly Transliterator $transliterator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $city = $request->query('city');
        $language = $request->query('lang');

        $origin = null;

        if ($lat !== null && $lng !== null && is_numeric($lat) && is_numeric($lng)) {
            try {
                $origin = new Coordinates((float) $lat, (float) $lng);
            } catch (InvalidArgumentException $exception) {
                return response()->json(['message' => $exception->getMessage()], 400);
            }
        } elseif (is_string($city) && trim($city) !== '') {
            $origin = $this->resolveCityOrigin($city);
        }

        $response = $origin !== null
            ? $this->router->route($origin, redFlag: false, language: is_string($language) && $language !== '' ? $language : null)
            : $this->phoneOnlyResponse();

        return response()->json($this->toPayload($response));
    }

    /**
     * Ustav §8: telefon+upozorenje bez pretrage kad nema ni koordinata ni prepoznatog grada —
     * odgovor NIKAD nije prazan, ni u ovom najranijem koraku prije unosa lokacije.
     */
    private function phoneOnlyResponse(): EmergencyResponse
    {
        return new EmergencyResponse(
            emergencyNotice: EmergencyRouter::EMERGENCY_NOTICE,
            emergencyPhonePublic: $this->router->emergencyPhonePublic(),
            locations: [],
            radiusExpandedToKm: null,
        );
    }

    /**
     * Rucni unos grada (DIRECTORY-GEO.md "Pristupacnost", isti princip kao PracticeSearchService)
     * razrjesen u koordinate preko postojece javne, geokodirane lokacije u tom gradu — najbolja
     * dostupna aproksimacija bez posebnog city-centroid geokodera. Vraca null ako nijedna javna
     * geokodirana lokacija ne odgovara unesenom gradu (poziva se phoneOnlyResponse()).
     */
    private function resolveCityOrigin(string $city): ?Coordinates
    {
        $cityTerm = trim($city);

        $normalized = $this->transliterator->isCyrillic($cityTerm)
            ? $this->transliterator->toLatin($cityTerm)
            : $cityTerm;

        /** @var object{latitude: string, longitude: string}|null $row */
        $row = DB::selectOne(
            <<<'SQL'
                SELECT latitude, longitude
                FROM locations
                WHERE city ILIKE ? AND geocode_status = 'geocoded' AND public_listed = true
                ORDER BY id ASC
                LIMIT 1
                SQL,
            [$normalized],
        );

        if ($row === null) {
            return null;
        }

        return new Coordinates((float) $row->latitude, (float) $row->longitude);
    }

    /**
     * @return array{
     *     emergency_notice: string,
     *     emergency_phone_public: string,
     *     results: list<array<string, mixed>>,
     *     radius_expanded_to_km: ?float,
     * }
     */
    private function toPayload(EmergencyResponse $response): array
    {
        $meta = $this->locationMeta($response->locations);

        return [
            'emergency_notice' => $response->emergencyNotice,
            'emergency_phone_public' => $response->emergencyPhonePublic,
            'results' => array_map(
                fn (EmergencyDutyLocation $location): array => $this->toOptionPayload(
                    $location,
                    $meta[$location->locationId] ?? ['public_slug' => null, 'languages' => []],
                ),
                $response->locations,
            ),
            'radius_expanded_to_km' => $response->radiusExpandedToKm,
        ];
    }

    /**
     * @param  array{public_slug: ?string, languages: list<string>}  $meta
     * @return array<string, mixed>
     */
    private function toOptionPayload(EmergencyDutyLocation $location, array $meta): array
    {
        return [
            'location_id' => $location->locationId,
            'public_slug' => $meta['public_slug'],
            'name' => $location->name,
            'distance_km' => $location->distanceKm,
            'phone' => $location->phone,
            'open_until' => $location->dutyUntil->toIso8601String(),
            'walk_in_only' => $location->walkInOnly,
            'languages' => $meta['languages'],
            // EMERGENCY-CARE.md "Dezurni raspored": walk-in-only = bez zakazivanja; bookable = da.
            'booking_available' => ! $location->walkInOnly,
        ];
    }

    /**
     * Jedna serijska (batchovana) obogacujuca upit umjesto N+1 — javni cross-tenant citalac
     * (isti obrazac kao PracticeSearchService), namjerno sirovi SQL bez Eloquent tenant scope-a.
     *
     * @param  list<EmergencyDutyLocation>  $locations
     * @return array<string, array{public_slug: ?string, languages: list<string>}>
     */
    private function locationMeta(array $locations): array
    {
        if ($locations === []) {
            return [];
        }

        $ids = array_map(static fn (EmergencyDutyLocation $location): string => $location->locationId, $locations);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        /** @var list<object{id: string, public_slug: ?string}> $slugRows */
        $slugRows = DB::select(
            "SELECT id, public_slug FROM locations WHERE id IN ({$placeholders})",
            $ids,
        );

        /** @var list<object{location_id: string, language_code: string}> $languageRows */
        $languageRows = DB::select(
            "SELECT location_id, language_code FROM location_languages WHERE location_id IN ({$placeholders})",
            $ids,
        );

        $languagesByLocation = [];
        foreach ($languageRows as $row) {
            $languagesByLocation[(string) $row->location_id][] = (string) $row->language_code;
        }

        $meta = [];
        foreach ($slugRows as $row) {
            $meta[(string) $row->id] = [
                'public_slug' => $row->public_slug !== null ? (string) $row->public_slug : null,
                'languages' => $languagesByLocation[(string) $row->id] ?? [],
            ];
        }

        return $meta;
    }
}

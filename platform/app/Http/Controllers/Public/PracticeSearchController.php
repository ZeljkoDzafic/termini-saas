<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Directory\Languages\Iso6391Languages;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchResult;
use App\Domain\Directory\Search\PracticeSearchResultPage;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Domain\Directory\Search\PracticeSearchSort;
use App\Domain\Directory\Search\RadiusSearch;
use App\Http\Controllers\Controller;
use App\Models\Location;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * T803 (tasks.md, `contracts/openapi.yaml` "/public/practices", `docs/agents/RECIPES.md`
 * "Recept: novi javni endpoint"): javna, neautentikovana pretraga direktorijuma ordinacija.
 *
 * NAMJERNO bez "tenant"/"tenant.required" middleware-a — ovo je cross-tenant javna pretraga,
 * App\Support\Tenancy\TenantContext se ovdje nikad ne postavlja niti je potreban.
 * `PracticeSearchService::search()` interno radi preko `DB::select()` (sirovi SQL), ne preko
 * Eloquent modela, pa global tenant scope i `MissingTenantContextException` uopste nisu u igri
 * za samu pretragu/filtriranje/sortiranje/paginaciju — ta logika se ovdje NE ponavlja, samo se
 * poziva.
 *
 * Jedini razlog zasto ovaj kontroler ipak dodaje sopstveni upit (`resolveOrganizationIds()`)
 * je sto `PracticeSearchResult` DTO ne nosi `organization_id`, a `PracticeSearchItem` u
 * openapi ugovoru ga zahtijeva kao obavezno polje — to je popuna nedostajuceg polja radi
 * ugovora, ne ponavljanje filter/rank logike servisa. Koristi isti `withoutTenantScope()`
 * obrazac kao `PublicProfileService` (anonimni, cross-tenant javni upit).
 */
final class PracticeSearchController extends Controller
{
    public function __construct(private readonly PracticeSearchService $searchService) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $this->validateQuery($request);

        $query = $this->buildQuery($validated);

        $resultPage = $this->searchService->search($query);

        return response()->json($this->present($resultPage));
    }

    /**
     * @return array{
     *     lat?: numeric-string|int|float|null,
     *     lng?: numeric-string|int|float|null,
     *     city?: string|null,
     *     radius_km?: numeric-string|int|float|null,
     *     service?: string|null,
     *     lang?: string|null,
     *     open_now?: bool|string|null,
     *     emergency?: bool|string|null,
     *     accepting_new_patients?: bool|string|null,
     *     price_min?: numeric-string|int|float|null,
     *     price_max?: numeric-string|int|float|null,
     *     page?: numeric-string|int|null,
     *     per_page?: numeric-string|int|null,
     *     sort?: string|null,
     * }
     */
    private function validateQuery(Request $request): array
    {
        $sortValues = array_map(static fn (PracticeSearchSort $sort): string => $sort->value, PracticeSearchSort::cases());

        // Samo dokumentovani parametri iz openapi.yaml (+ price_min/price_max iz tasks.md T803
        // "cjenovni raspon" acceptance kriterija, koje PracticeSearchQuery vec podrzava) prolaze
        // validaciju; svaki drugi query parametar klijenta se tiho ignorise (Request::validate()
        // vraca samo navedene kljuceve), nikad ne dolazi do SQL sloja.
        /**
         * @var array{
         *     lat?: numeric-string|int|float|null,
         *     lng?: numeric-string|int|float|null,
         *     city?: string|null,
         *     radius_km?: numeric-string|int|float|null,
         *     service?: string|null,
         *     lang?: string|null,
         *     open_now?: bool|string|null,
         *     emergency?: bool|string|null,
         *     accepting_new_patients?: bool|string|null,
         *     price_min?: numeric-string|int|float|null,
         *     price_max?: numeric-string|int|float|null,
         *     page?: numeric-string|int|null,
         *     per_page?: numeric-string|int|null,
         *     sort?: string|null,
         * } $validated
         */
        $validated = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'city' => ['nullable', 'string', 'max:255'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'service' => ['nullable', 'string', 'max:255'],
            'lang' => ['nullable', 'string', 'size:2', $this->iso6391Rule()],
            'open_now' => ['nullable', 'boolean'],
            'emergency' => ['nullable', 'boolean'],
            'accepting_new_patients' => ['nullable', 'boolean'],
            'price_min' => ['nullable', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'min:0', 'gte:price_min'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort' => ['nullable', Rule::in($sortValues)],
        ]);

        // DIRECTORY-GEO.md "Pretraga": grad je obavezna alternativa geolokaciji, ne fallback —
        // ali pretraga i dalje mora imati BAR jedan prostorni okvir (grad ILI koordinate),
        // inace PracticeSearchQuery baca InvalidArgumentException. Ovdje se ta greska pretvara
        // u standardnu 422 validacionu gresku umjesto da procuri kao 500.
        if (($validated['city'] ?? null) === null && ($validated['lat'] ?? null) === null) {
            throw ValidationException::withMessages([
                'city' => ['Potreban je grad (city) ili koordinate (lat i lng).'],
            ]);
        }

        return $validated;
    }

    private function iso6391Rule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Iso6391Languages::isValid($value)) {
                $fail('Polje lang mora biti validan ISO 639-1 kod jezika.');
            }
        };
    }

    /**
     * @param  array{
     *     lat?: numeric-string|int|float|null,
     *     lng?: numeric-string|int|float|null,
     *     city?: string|null,
     *     radius_km?: numeric-string|int|float|null,
     *     service?: string|null,
     *     lang?: string|null,
     *     open_now?: bool|string|null,
     *     emergency?: bool|string|null,
     *     accepting_new_patients?: bool|string|null,
     *     price_min?: numeric-string|int|float|null,
     *     price_max?: numeric-string|int|float|null,
     *     page?: numeric-string|int|null,
     *     per_page?: numeric-string|int|null,
     *     sort?: string|null,
     * }  $validated
     */
    private function buildQuery(array $validated): PracticeSearchQuery
    {
        $coordinates = isset($validated['lat'], $validated['lng'])
            ? new Coordinates((float) $validated['lat'], (float) $validated['lng'])
            : null;

        $sort = isset($validated['sort'])
            ? PracticeSearchSort::from((string) $validated['sort'])
            : PracticeSearchSort::Relevance;

        return new PracticeSearchQuery(
            coordinates: $coordinates,
            city: $validated['city'] ?? null,
            radiusKm: isset($validated['radius_km']) ? (float) $validated['radius_km'] : (float) RadiusSearch::DEFAULT_RADIUS_KM,
            service: $validated['service'] ?? null,
            language: isset($validated['lang']) ? mb_strtolower((string) $validated['lang']) : null,
            openNow: $this->toNullableBool($validated, 'open_now'),
            emergency: $this->toNullableBool($validated, 'emergency'),
            acceptingNewPatients: $this->toNullableBool($validated, 'accepting_new_patients'),
            priceMin: isset($validated['price_min']) ? (float) $validated['price_min'] : null,
            priceMax: isset($validated['price_max']) ? (float) $validated['price_max'] : null,
            sort: $sort,
            page: isset($validated['page']) ? (int) $validated['page'] : 1,
            perPage: isset($validated['per_page']) ? (int) $validated['per_page'] : 20,
        );
    }

    /**
     * @param  array<string, bool|string|int|float|null>  $validated
     */
    private function toNullableBool(array $validated, string $key): ?bool
    {
        if (! array_key_exists($key, $validated) || $validated[$key] === null) {
            return null;
        }

        return filter_var($validated[$key], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array<string, int>}
     */
    private function present(PracticeSearchResultPage $resultPage): array
    {
        $organizationIdsByLocation = $this->resolveOrganizationIds($resultPage->items);

        $items = array_map(
            fn (PracticeSearchResult $result): array => [
                'organization_id' => $organizationIdsByLocation[$result->locationId] ?? null,
                'location_id' => $result->locationId,
                'public_slug' => $result->publicSlug,
                'name' => $result->name,
                'city' => $result->city,
                'distance_km' => $result->distanceKm,
                'open_now' => $result->openNow,
                'languages' => $result->languageCodes,
                'emergency_capable' => $result->emergencyCapable,
                'accepting_new_patients' => $result->acceptingNewPatients,
                'rating' => $result->ratingAverage,
                'review_count' => $result->reviewsCount,
                'sponsored' => $result->sponsored,
                'next_available_slot' => null,
            ],
            $resultPage->items,
        );

        $totalPages = $resultPage->perPage > 0 ? (int) ceil($resultPage->total / $resultPage->perPage) : 0;

        return [
            'items' => $items,
            'pagination' => [
                'page' => $resultPage->page,
                'per_page' => $resultPage->perPage,
                'total_items' => $resultPage->total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * @param  list<PracticeSearchResult>  $results
     * @return Collection<string, string>
     */
    private function resolveOrganizationIds(array $results): Collection
    {
        $locationIds = array_values(array_unique(array_map(
            static fn (PracticeSearchResult $result): string => $result->locationId,
            $results,
        )));

        if ($locationIds === []) {
            /** @var Collection<string, string> */
            return new Collection;
        }

        // withoutTenantScope() je namjeran (isti obrazac kao PublicProfileService): anonimni,
        // cross-tenant javni odgovor, TenantContext ovdje nikad nije postavljen.
        /** @var Collection<string, string> */
        return Location::withoutTenantScope()
            ->whereIn('id', $locationIds)
            ->pluck('organization_id', 'id');
    }
}

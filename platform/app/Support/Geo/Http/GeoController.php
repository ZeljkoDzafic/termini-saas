<?php

namespace App\Support\Geo\Http;

use App\Support\Geo\GeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class GeoController extends Controller
{
    public function cities(Request $request, GeoService $geo): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('geo.route.max_results', 20)],
        ]);

        $results = $geo->searchCities((string) ($data['q'] ?? ''), $data['country'] ?? null, (int) ($data['limit'] ?? 10), app()->getLocale());

        return $this->cached(response()->json(['data' => $results]));
    }

    public function countries(GeoService $geo): JsonResponse
    {
        $locale = app()->getLocale();
        $data = $geo->countries()->map(fn ($c) => [
            'code' => $c->code, 'name' => $c->localizedName($locale), 'phone_code' => $c->phone_code, 'currency' => $c->currency_code,
        ])->values();

        return $this->cached(response()->json(['data' => $data]));
    }

    private function cached(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'public, max-age='.(int) config('geo.route.cache_seconds', 60));
    }
}

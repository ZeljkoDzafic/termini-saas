<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\SlotDiscoveryService;
use App\Enums\BookingMode;
use App\Models\Location;
use App\Models\PriceItem;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Podaci za widget na sajtu ordinacije (spec 002 PX-19): javne usluge, prikaz cijene i prva
 * slobodna vremena. Samo ono sto je vec javno na profilu; klik u widgetu otvara nasu stranicu
 * za zakazivanje u novom tabu (bez kolacica trece strane i bez iframe-a).
 *
 * CORS: Access-Control-Allow-Origin dobija SAMO origin koji je ordinacija registrovala
 * (locations.widget_origins). Bez toga browser ne pusta sajt da procita odgovor.
 */
final class BookingWidgetController
{
    private const int FIRST_TIMES = 4;

    public function __construct(
        private readonly SlotDiscoveryService $slots,
        private readonly PricingDisplayService $pricing,
    ) {}

    public function __invoke(Request $request, string $slug): JsonResponse
    {
        $location = Location::withoutTenantScope()->where('public_slug', $slug)->where('public_listed', true)->first();

        if (! $location instanceof Location) {
            return response()->json(['message' => 'Ordinacija nije javno dostupna.'], 404);
        }

        // API grupa nema SetUiLocale: jezik widgeta bira sajt ordinacije (data-lang).
        $lang = $request->query('lang');

        if (is_string($lang) && in_array($lang, ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'], true)) {
            app()->setLocale($lang);
        }

        $payload = Cache::remember('widget:'.$location->id.':'.app()->getLocale(), 60, fn (): array => $this->payload($location));

        $response = response()->json($payload)->header('Cache-Control', 'public, max-age=60')->header('Vary', 'Origin');
        $origin = $request->headers->get('Origin');

        if (is_string($origin) && in_array(rtrim($origin, '/'), array_map(fn (string $o): string => rtrim($o, '/'), $location->widget_origins), true)) {
            $response->header('Access-Control-Allow-Origin', $origin);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Location $location): array
    {
        $from = CarbonImmutable::now($location->timezone)->addHour()->startOfHour();
        $to = $from->addDays(7);
        $bookUrl = route('public.book', ['slug' => $location->public_slug]);
        $services = [];

        $list = Service::withoutTenantScope()
            ->where('organization_id', $location->organization_id)
            ->where('public', true)
            ->where('booking_mode', '!=', BookingMode::StaffOnly->value)
            ->orderBy('name')
            ->limit(12)
            ->get();

        foreach ($list as $service) {
            $price = PriceItem::withoutTenantScope()->where('service_id', $service->id)->where('active', true)->first();
            $times = [];

            foreach ($this->slots->publicFreeSlots($location, $service, $from->utc(), $to->utc()) as $slot) {
                $start = CarbonImmutable::parse($slot['starts_at'])->setTimezone($location->timezone);
                $times[] = [
                    'label' => $start->translatedFormat('D d.m.').' '.$start->format('H:i'),
                    'url' => $bookUrl.'?'.http_build_query(['usluga' => $service->id, 'datum' => $start->toDateString(), 'termin' => $slot['provider_id'].'|'.$start->utc()->toIso8601String()]),
                ];

                if (count($times) >= self::FIRST_TIMES) {
                    break;
                }
            }

            $services[] = [
                'name' => $service->name,
                'duration_min' => $service->duration_min,
                'price' => $price instanceof PriceItem ? $this->pricing->display($price) : null,
                'times' => $times,
                'url' => $bookUrl.'?'.http_build_query(['usluga' => $service->id]),
            ];
        }

        return [
            'practice' => $location->name,
            'book_url' => $bookUrl,
            'labels' => [
                'title' => __('ui.widget_title'),
                'book' => __('ui.book_cta'),
                'more' => __('ui.widget_more_times'),
                'none' => __('ui.widget_no_times'),
                'powered' => config('app.name'),
            ],
            'services' => $services,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\EffectiveService;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Tables\TableAvailability;
use App\Enums\BookingMode;
use App\Models\Location;
use App\Models\PriceItem;
use App\Models\Service;
use App\Models\ServiceVariant;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Podaci za widget na sajtu biznisa: javne usluge, prikaz cijene i prva
 * slobodna vremena. Samo ono sto je vec javno na profilu; klik u widgetu otvara nasu stranicu
 * za zakazivanje u novom tabu (bez kolacica trece strane i bez iframe-a).
 *
 * CORS: Access-Control-Allow-Origin dobija SAMO origin koji je biznis registrovao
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
            return response()->json(['message' => 'Biznis nije javno dostupan.'], 404);
        }

        // API grupa nema SetUiLocale: jezik widgeta bira sajt biznisa (data-lang).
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
        if ($location->table_booking_enabled) {
            return $this->tablePayload($location);
        }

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
            $variants = PublicBookingService::publicVariants($location, $service);

            if ($variants->isEmpty()) {
                $services[] = [
                    'name' => $service->name,
                    'duration_min' => $service->duration_min,
                    'price' => $price instanceof PriceItem ? $this->pricing->display($price) : null,
                    'variants' => [],
                    'times' => $this->firstTimes($location, $service, $bookUrl, $from, $to, null),
                    'url' => $bookUrl.'?'.http_build_query(['usluga' => $service->id]),
                ];

                continue;
            }

            // Usluga sa varijantama: vrijeme i cijena zavise od varijante, pa se slobodna vremena racunaju po varijanti
            // (rezultat je kesiran 60 s), a link vodi na izbor sa unaprijed odabranom varijantom.
            $variantRows = [];

            foreach ($variants as $variant) {
                $variantRows[] = [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'duration_min' => $variant->duration_min,
                    'price' => $variant->price_amount !== null ? $this->variantPrice($variant, $price) : null,
                    'times' => $this->firstTimes($location, EffectiveService::of($service, $variant), $bookUrl, $from, $to, $variant->id),
                    'url' => $bookUrl.'?'.http_build_query(['usluga' => $service->id, 'varijanta' => $variant->id]),
                ];
            }

            $services[] = [
                'name' => $service->name,
                'duration_min' => $service->duration_min,
                'price' => $price instanceof PriceItem ? $this->pricing->display($price) : null,
                'variants' => $variantRows,
                'times' => [],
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

    /**
     * Lokal sa rezervacijom stola: jedan red "Rezervacija stola" sa prvim slobodnim vremenima za dvije osobe; klik vodi na stranicu rezervacije
     * sa unaprijed izabranim danom, brojem gostiju i terminom (isti widget.js, bez izmjene).
     *
     * @return array<string, mixed>
     */
    private function tablePayload(Location $location): array
    {
        $bookUrl = route('public.table-booking', ['slug' => $location->public_slug]);
        $times = RunsInTenant::run($location->organization_id, function () use ($location, $bookUrl): array {
            $out = [];
            $now = CarbonImmutable::now($location->timezone);

            for ($i = 0; $i < 7 && count($out) < self::FIRST_TIMES; $i++) {
                foreach (app(TableAvailability::class)->slots($location, $now->addDays($i)->toDateString(), 2) as $slot) {
                    $start = $slot->start->setTimezone($location->timezone);
                    $out[] = [
                        'label' => $start->translatedFormat('D d.m.').' '.$start->format('H:i'),
                        'url' => $bookUrl.'?'.http_build_query(['datum' => $start->toDateString(), 'osoba' => 2, 'termin' => $slot->start->toIso8601String()]),
                    ];

                    if (count($out) >= self::FIRST_TIMES) {
                        break;
                    }
                }
            }

            return $out;
        });

        return [
            'practice' => $location->name,
            'book_url' => $bookUrl,
            'type' => 'table',
            'labels' => [
                'title' => __('tables.widget.title'),
                'book' => __('tables.widget.book'),
                'more' => __('ui.widget_more_times'),
                'none' => __('tables.widget.none'),
                'powered' => config('app.name'),
            ],
            'services' => [[
                'name' => __('tables.widget.row'),
                'duration_min' => null,
                'price' => null,
                'variants' => [],
                'times' => $times,
                'url' => $bookUrl,
            ]],
        ];
    }

    private function variantPrice(ServiceVariant $variant, ?PriceItem $price): string
    {
        return sprintf('%s %s', number_format((float) $variant->price_amount, 2, ',', '.'), $price instanceof PriceItem ? $price->currency : 'BAM');
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    private function firstTimes(Location $location, Service $service, string $bookUrl, CarbonImmutable $from, CarbonImmutable $to, ?string $variantId): array
    {
        $times = [];

        foreach ($this->slots->publicFreeSlots($location, $service, $from->utc(), $to->utc()) as $slot) {
            $start = CarbonImmutable::parse($slot['starts_at'])->setTimezone($location->timezone);
            $query = ['usluga' => $service->id, 'datum' => $start->toDateString(), 'termin' => $slot['provider_id'].'|'.$start->utc()->toIso8601String()];

            if ($variantId !== null) {
                $query['varijanta'] = $variantId;
            }

            $times[] = [
                'label' => $start->translatedFormat('D d.m.').' '.$start->format('H:i'),
                'url' => $bookUrl.'?'.http_build_query($query),
            ];

            if (count($times) >= self::FIRST_TIMES) {
                break;
            }
        }

        return $times;
    }
}

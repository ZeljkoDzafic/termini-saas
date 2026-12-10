<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Directory\Geo\CityLookup;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchResultPage;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Domain\Directory\Search\PracticeSearchSort;
use App\Domain\Directory\Search\RadiusSearch;
use App\Domain\Presets\PresetRegistry;
use App\Models\City;
use App\Models\Country;
use App\Models\Location;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Javni, neautentikovan Livewire direktorijum (isto obrazloženje kao
 * App\Http\Controllers\Public\PracticeSearchController — grad je obavezna alternativa GPS-u, ne
 * fallback drugog reda). Poziva PracticeSearchService direktno (isti servis kao HTTP endpoint), ne
 * kroz HTTP self-call — nema smisla da server sam sebi šalje zahtjev za istu logiku.
 */
final class PracticeDirectory extends Component
{
    // #[Url]: pretraga sa pocetne stranice (`/biznisi?city=Mostar`) i link koji se moze podijeliti.
    #[Url(except: '')]
    public string $city = '';

    public ?float $lat = null;

    public ?float $lng = null;

    public string $service = '';

    public string $language = '';

    /** Djelatnost (kljuc vgradjenog preseta); prazno = sve. */
    #[Url(except: '')]
    public string $activity = '';

    #[Url(except: false)]
    public bool $openNow = false;

    #[Url(except: false)]
    public string $sort = 'relevance';

    public int $page = 1;

    public function useMyLocation(float $lat, float $lng): void
    {
        $this->lat = $lat;
        $this->lng = $lng;
        $this->city = '';
        $this->page = 1;
    }

    public function updatedCity(): void
    {
        // Ručni unos grada je ravnopravna alternativa geolokaciji (DIRECTORY-GEO.md
        // "Pristupačnost") — čim korisnik upiše grad, koordinate se odbacuju da ne dođe u sukob.
        if (trim($this->city) !== '') {
            $this->lat = null;
            $this->lng = null;
        }

        $this->page = 1;
    }

    public function updatedService(): void
    {
        $this->page = 1;
    }

    public function updatedActivity(): void
    {
        $this->page = 1;
    }

    public function updatedLanguage(): void
    {
        $this->page = 1;
    }

    public function updatedOpenNow(): void
    {
        $this->page = 1;
    }

    public function updatedEmergency(): void
    {
        $this->page = 1;
    }

    public function updatedSort(): void
    {
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * Predlozi grada iz geo šifarnika (`cities`) za `<datalist>` u formi filtera.
     *
     * NAMJERNO NE mijenja ponašanje filtera: `$this->city` ostaje slobodan tekst i ide u
     * PracticeSearchQuery neizmijenjen, a HTML `<datalist>` po specifikaciji NE ograničava unos
     * (za razliku od `<select>`) — korisnik smije upisati grad koji nije u šifarniku i pretraga
     * ga i dalje izvršava preko `l.city ILIKE ?`. Šifarnik je predlog, nikad ograničenje
     * (produktni zahtjev, komentar grupe 5 u migraciji 0001_01_01_000016).
     *
     * Prazan unos daje najveće gradove regiona kao početni sadržaj liste; grad koji nije u
     * šifarniku daje praznu listu bez izuzetka (vidi CityLookup::search).
     *
     * @return list<string>
     */
    public function citySuggestions(): array
    {
        return app(CityLookup::class)->suggestNames($this->city, limit: 8);
    }

    public function chooseCity(string $city): void
    {
        $this->city = $city;
        $this->updatedCity();
    }

    public function clearCity(): void
    {
        $this->city = '';
        $this->lat = null;
        $this->lng = null;
        $this->page = 1;
    }

    /**
     * Gradovi grupisani po drzavama regiona (redoslijed: BiH, Srbija, Hrvatska, Crna Gora,
     * Sjeverna Makedonija, Slovenija, pa ostale aktivne), nazivi na jeziku korisnika.
     *
     * @return list<array{code: string, name: string, cities: list<array{value: string, label: string, count: int}>}>
     */
    public function cityGroups(): array
    {
        $locale = app()->getLocale();
        $counts = $this->practiceCounts();

        return Cache::remember('directory:city-groups:'.$locale.':'.md5((string) json_encode($counts)), 300, function () use ($locale, $counts): array {
            $order = ['BA', 'RS', 'HR', 'ME', 'MK', 'SI'];
            $countries = Country::query()->where('active', true)->get()
                ->sortBy(fn (Country $c): int => ($i = array_search($c->code, $order, true)) === false ? 99 : (int) $i);
            $groups = [];

            foreach ($countries as $country) {
                $cities = City::query()->where('country_code', $country->code)->where('active', true)->get()
                    ->map(fn (City $c): array => [
                        'value' => $c->name,
                        'label' => self::localized($c->name_localized, $locale, $c->name),
                        'count' => $counts[mb_strtolower($c->name)] ?? 0,
                    ])
                    ->sortBy('label', SORT_LOCALE_STRING)
                    ->values()
                    ->all();

                if ($cities !== []) {
                    $groups[] = ['code' => $country->code, 'name' => self::localized($country->name_localized, $locale, $country->name), 'cities' => array_values($cities)];
                }
            }

            return $groups;
        });
    }

    /**
     * Broj javno vidljivih lokacija po gradu (kljuc: naziv grada malim slovima).
     *
     * @return array<string, int>
     */
    private function practiceCounts(): array
    {
        return Cache::remember('directory:practice-counts', 120, fn (): array => Location::withoutTenantScope()
            ->where('public_listed', true)
            ->whereNotNull('city')
            ->select(DB::raw('lower(city) as c'), DB::raw('count(*) as n'))
            ->groupBy(DB::raw('lower(city)'))
            ->get()
            ->mapWithKeys(fn (Location $row): array => [(is_string($row->getAttribute('c')) ? $row->getAttribute('c') : '') => is_numeric($row->getAttribute('n')) ? (int) $row->getAttribute('n') : 0])
            ->all());
    }

    /**
     * @param  array<string, string>  $names
     */
    private static function localized(array $names, string $locale, string $fallback): string
    {
        // U sifarniku 'sr' nosi CIRILICNI oblik, a nas 'sr' jezik je latinica: latinicni naziv je
        // vec u $fallback (`name`).
        return match ($locale) {
            'sr-Cyrl' => $names['sr'] ?? $fallback,
            'sr' => $names['bs'] ?? $fallback,
            default => $names[$locale] ?? $fallback,
        };
    }

    #[Layout('components.layouts.public', ['title' => 'Pronađi biznis'])]
    public function render(): View
    {
        $resultPage = $this->hasSpatialAnchor() ? $this->search() : null;
        $groups = $this->cityGroups();

        return view('livewire.public.practice-directory', [
            'resultPage' => $resultPage,
            'cityGroups' => $groups,
            'activities' => $this->activities(),
            'popular' => collect($groups)->flatMap(fn (array $g): array => array_map(fn (array $c): array => $c + ['country' => $g['code']], $g['cities']))
                ->filter(fn (array $c): bool => $c['count'] > 0)
                ->sortByDesc('count')
                ->values()
                ->all(),
        ]);
    }

    /**
     * Djelatnosti za filter: vgradjeni presetovi koje je platforma ukljucila (naziv na jeziku posjetioca).
     *
     * @return array<string, string>
     */
    private function activities(): array
    {
        $out = [];

        foreach (app(PresetRegistry::class)->catalog(app()->getLocale(), false) as $card) {
            $out[$card['key']] = $card['name'];
        }

        return $out;
    }

    private function hasSpatialAnchor(): bool
    {
        return trim($this->city) !== '' || ($this->lat !== null && $this->lng !== null);
    }

    private function search(): PracticeSearchResultPage
    {
        $query = new PracticeSearchQuery(
            coordinates: $this->lat !== null && $this->lng !== null ? new Coordinates($this->lat, $this->lng) : null,
            city: trim($this->city) !== '' ? trim($this->city) : null,
            radiusKm: RadiusSearch::DEFAULT_RADIUS_KM,
            service: trim($this->service) !== '' ? trim($this->service) : null,
            language: $this->language !== '' ? $this->language : null,
            activity: $this->activity !== '' ? $this->activity : null,
            openNow: $this->openNow ? true : null,
            sort: PracticeSearchSort::tryFrom($this->sort) ?? PracticeSearchSort::Relevance,
            page: $this->page,
            perPage: 12,
        );

        return app(PracticeSearchService::class)->search($query);
    }
}

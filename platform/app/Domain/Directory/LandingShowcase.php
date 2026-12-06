<?php

declare(strict_types=1);

namespace App\Domain\Directory;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Models\Location;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Podaci za pocetnu stranicu: stvarne brojke i stvarne ordinacije iz imenika, nikad izmisljene.
 *
 * Isti uslov vidljivosti kao javni imenik (PracticeSearchService): `public_listed = true` i bar
 * jedan red radnog vremena (DIRECTORY-GEO.md). Sekcija sa nula ordinacija se na stranici ne
 * prikazuje, umjesto da pokazuje "0 ordinacija".
 *
 * Kesira se kratko (60 s): pocetna je najposjecenija stranica, a "otvoreno sada" ne smije biti
 * zastarjelo vise od minute. Kes sadrzi samo javne podatke organizacija, nikad podatke pacijenata.
 *
 * @phpstan-type FeaturedPractice array{name: string, slug: string, city: string, open_now: bool, emergency: bool, languages: list<string>, dentists: int, initials: string}
 * @phpstan-type Showcase array{practices: int, dentists: int, cities: int, featured: list<FeaturedPractice>, popular_cities: list<array{city: string, count: int}>}
 */
final class LandingShowcase
{
    public const string CACHE_KEY = 'landing:showcase:v1';

    // Interfejs, ne konkretna klasa: ista kanonska implementacija kao imenik i profil
    // (AvailabilityOpenNowResolver, uracunava drzavne praznike i zatvaranja). Nalaz Codex review-a
    // na PR #7: direktna klasa bi na praznik prikazala ordinaciju kao otvorenu.
    public function __construct(private readonly OpenNowResolver $openNow) {}

    /**
     * @return Showcase
     */
    public function get(): array
    {
        /** @var Showcase $data */
        $data = Cache::remember(self::CACHE_KEY, 60, fn (): array => $this->build());

        return $data;
    }

    /**
     * @return Showcase
     */
    public function build(): array
    {
        $visible = DB::table('locations as l')
            ->where('l.public_listed', true)
            ->whereExists(fn (Builder $q) => $q->select(DB::raw(1))->from('location_opening_hours as oh')->whereColumn('oh.location_id', 'l.id'));

        $practices = (clone $visible)->count();

        $dentists = (int) DB::table('provider_engagements as pe')
            ->joinSub((clone $visible)->select('l.id'), 'v', 'v.id', '=', 'pe.location_id')
            ->where('pe.booking_enabled', true)
            ->distinct()
            ->count('pe.provider_id');

        $popular = (clone $visible)
            ->whereNotNull('l.city')
            ->select('l.city', DB::raw('count(*) as total'))
            ->groupBy('l.city')
            ->orderByDesc('total')
            ->orderBy('l.city')
            ->limit(8)
            ->get()
            ->map(fn (object $row): array => ['city' => self::str($row->city ?? null), 'count' => self::int($row->total ?? null)])
            ->values()
            ->all();

        $rows = (clone $visible)
            ->select('l.id', 'l.name', 'l.public_slug', 'l.city', 'l.emergency_capable')
            ->whereNotNull('l.public_slug')
            ->orderByDesc('l.emergency_capable')
            ->orderBy('l.city')
            ->limit(6)
            ->get();

        $ids = $rows->pluck('id')->map(fn (mixed $id): string => self::str($id))->all();

        $languages = DB::table('location_languages')
            ->whereIn('location_id', $ids)
            ->orderBy('language_code')
            ->get(['location_id', 'language_code'])
            ->groupBy('location_id');

        $dentistCounts = DB::table('provider_engagements')
            ->whereIn('location_id', $ids)
            ->where('booking_enabled', true)
            ->select('location_id', DB::raw('count(distinct provider_id) as total'))
            ->groupBy('location_id')
            ->pluck('total', 'location_id');

        $locations = Location::withoutTenantScope()->whereIn('id', $ids)->get()->keyBy('id');

        $featured = [];

        foreach ($rows as $row) {
            $id = self::str($row->id ?? null);
            $location = $locations->get($id);
            $name = self::str($row->name ?? null);

            $featured[] = [
                'name' => $name,
                'slug' => self::str($row->public_slug ?? null),
                'city' => self::str($row->city ?? null),
                'open_now' => $location instanceof Location && $this->openNow->isOpenNow($location),
                'emergency' => (bool) $row->emergency_capable,
                'languages' => array_values(array_map(
                    fn (object $lang): string => self::str($lang->language_code ?? null),
                    $languages->get($id)?->all() ?? [],
                )),
                'dentists' => self::int($dentistCounts[$id] ?? 0),
                'initials' => self::initials($name),
            ];
        }

        return [
            'practices' => $practices,
            'dentists' => $dentists,
            'cities' => (clone $visible)->whereNotNull('l.city')->distinct()->count('l.city'),
            'featured' => $featured,
            'popular_cities' => array_values($popular),
        ];
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function initials(string $name): string
    {
        $clean = trim((string) preg_replace('/\s+—.*$/u', '', $name));
        $words = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters) ?: '•';
    }
}

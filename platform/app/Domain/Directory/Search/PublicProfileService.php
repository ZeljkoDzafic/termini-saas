<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Domain\Identity\PublicProviderProfileSerializer;
use App\Domain\Marketplace\PricingDisplayService;
use App\Domain\Marketplace\SponsoredPlacementService;
use App\Models\Location;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\PracticeMedia;
use App\Models\PracticeTeamMember;
use App\Models\PriceItem;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * Sastavlja javni profil lokacije po `public_slug` (DIRECTORY-GEO.md "Javni profil
 * ordinacije/lokacije", T805). `withoutTenantScope()` je namjeran: ovo je anonimni javni
 * endpoint, cross-tenant po definiciji (isto obrazlozenje kao u PracticeSearchService).
 *
 * Field-level vidljivost (DENTIST-PROFILES.md "Privatnost i vidljivost": public /
 * visible_to_patients / visible_to_practices / internal_platform_only) za polja stomatologa se
 * NE implementira ovdje nego u App\Domain\Identity\PublicProviderProfileSerializer (T109) —
 * jedan izvor istine koji dijele javni endpoint i Filament "Javni pregled" preview. Za ANONIMNI
 * javni odgovor prezivljava iskljucivo `public` nivo. Privatna adresa stomatologa, licni broj,
 * pun dokaz licence i interni raspored NIKAD ne ulaze u ovaj odgovor jer za njih uopste ne
 * postoji izvor u ovom upitu (nisu ni ucitani).
 */
final readonly class PublicProfileService
{
    public function __construct(
        private OpenNowResolver $openNowResolver,
        private SponsoredPlacementService $sponsoredPlacementService,
        private PricingDisplayService $pricingDisplayService,
        private PublicProviderProfileSerializer $providerProfileSerializer = new PublicProviderProfileSerializer,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws LocationNotPubliclyListedException
     */
    public function findBySlug(string $slug, string $preferredLanguage = 'bs'): array
    {
        $location = Location::withoutTenantScope()
            ->where('public_slug', $slug)
            ->first();

        if ($location === null || ! $location->public_listed) {
            throw new LocationNotPubliclyListedException(sprintf('Lokacija sa slugom "%s" nije javno objavljena.', $slug));
        }

        return $this->present($location, $preferredLanguage);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Location $location, string $preferredLanguage): array
    {
        $sponsoredCampaign = $this->sponsoredPlacementService->activeCampaignFor($location);

        return [
            'location_id' => $location->id,
            'name' => $location->name,
            'public_slug' => $location->public_slug,
            'city' => $location->city,
            'municipality' => $location->municipality,
            'street' => $location->street,
            'postal_code' => $location->postal_code,
            'country_code' => $location->country_code,
            // Javni pin — DIRECTORY-GEO.md "Javni profil ordinacije/lokacije": adresa/grad/geo
            // pin SU javni za lokaciju (za razliku od licne adrese stomatologa).
            'latitude' => $location->latitude !== null ? (float) $location->latitude : null,
            'longitude' => $location->longitude !== null ? (float) $location->longitude : null,
            'emergency_capable' => $location->emergency_capable,
            'emergency_phone' => $location->emergency_phone,
            'open_now' => $this->openNowResolver->isOpenNow($location),
            'opening_hours' => $this->presentOpeningHours($location),
            'languages' => $this->presentLanguages($location),
            'accepting_new_patients' => $this->acceptingNewPatients($location),
            'services' => $this->presentServices($location),
            'providers' => $this->presentProviders($location, $preferredLanguage),
            // Portreti su odvojeni od `providers` (isti redoslijed): serializer profila stomatologa
            // ostaje jedini izvor polja profila (isti izlaz i u Filament pregledu).
            'provider_portraits' => $this->presentPortraits($location),
            ...$this->presentMedia($location),
            'reviews' => $this->presentReviews($location),
            'sponsored' => $sponsoredCampaign !== null,
            'sponsored_disclosure_label' => $sponsoredCampaign?->disclosure_label,
        ];
    }

    /**
     * @return list<array{weekday: int, opens_at: string, closes_at: string}>
     */
    private function presentOpeningHours(Location $location): array
    {
        // withoutTenantScope() + upit direktno nad modelom (NE preko $location->openingHours()
        // relacije): LocationOpeningHour koristi BelongsToTenant, a relacija bi internim
        // newQuery() pozivom primijenila taj scope i pukla bez TenantContext-a u ovom
        // anonimnom, cross-tenant kontekstu — isto vazi za presentLanguages() ispod.
        //
        // `note` je namjerno izostavljen — interno polje osoblja, nije predvidjeno kao javno u
        // DIRECTORY-GEO.md ("radno vrijeme po danu, izvedeno iz location_opening_hours", bez
        // pomena internih napomena).
        return array_values(
            LocationOpeningHour::withoutTenantScope()
                ->where('location_id', $location->id)
                ->orderBy('weekday')
                ->get(['weekday', 'opens_at', 'closes_at'])
                ->filter(fn (LocationOpeningHour $row): bool => $row->opens_at !== null && $row->closes_at !== null)
                ->map(fn (LocationOpeningHour $row): array => [
                    'weekday' => $row->weekday,
                    'opens_at' => (string) $row->opens_at,
                    'closes_at' => (string) $row->closes_at,
                ])
                ->all()
        );
    }

    /**
     * @return list<array{language_code: string, staff_available: bool}>
     */
    private function presentLanguages(Location $location): array
    {
        return array_values(
            LocationLanguage::withoutTenantScope()
                ->where('location_id', $location->id)
                ->get(['language_code', 'staff_available'])
                ->map(fn (LocationLanguage $row): array => [
                    'language_code' => $row->language_code,
                    'staff_available' => $row->staff_available,
                ])
                ->all()
        );
    }

    private function acceptingNewPatients(Location $location): bool
    {
        return ProviderEngagement::withoutTenantScope()
            ->where('location_id', $location->id)
            ->where('accepting_new_patients', true)
            ->where('booking_enabled', true)
            ->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function presentServices(Location $location): array
    {
        return array_values(
            Service::withoutTenantScope()
                ->where('organization_id', $location->organization_id)
                ->where('public', true)
                ->get()
                ->map(function (Service $service): array {
                    $priceItem = PriceItem::withoutTenantScope()
                        ->where('service_id', $service->id)
                        ->where('active', true)
                        ->first();

                    return [
                        'name' => $service->name,
                        'category' => $service->category,
                        'emergency' => $service->emergency,
                        'price_display' => $priceItem !== null ? $this->pricingDisplayService->display($priceItem) : null,
                    ];
                })
                ->all()
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function presentProviders(Location $location, string $preferredLanguage): array
    {
        $providerIds = ProviderEngagement::withoutTenantScope()
            ->where('location_id', $location->id)
            ->pluck('provider_id')
            ->unique();

        return array_values(
            Provider::query()
                ->whereIn('id', $providerIds)
                ->with('profile', 'languages')
                ->get()
                // T109: cijela field-level vidljivost (i whitelist polja) zivi u
                // PublicProviderProfileSerializer — isti serializer koristi i Filament preview.
                ->map(fn (Provider $provider): array => $this->providerProfileSerializer->serialize($provider, $preferredLanguage))
                ->all()
        );
    }

    /**
     * @return list<?string> portret po stomatologu, istim redoslijedom kao presentProviders()
     */
    private function presentPortraits(Location $location): array
    {
        $providerIds = ProviderEngagement::withoutTenantScope()->where('location_id', $location->id)->pluck('provider_id')->unique();
        $urls = PracticeMedia::withoutTenantScope()->where('kind', 'portrait')->where('location_id', $location->id)->get()
            ->mapWithKeys(fn (PracticeMedia $m): array => [(string) $m->provider_id => $m->url()]);

        return array_values(Provider::query()->whereIn('id', $providerIds)->get()
            ->map(fn (Provider $p): ?string => $urls->get($p->id))
            ->all());
    }

    /**
     * Opis, logo, naslovna, galerija, portreti stomatologa i ostali javni tim (sestre, asistenti...).
     * Slike idu kroz /slike/{id}, koja ih isporucuje samo za javno vidljive lokacije.
     *
     * @return array{description: ?string, logo_url: ?string, cover_url: ?string, gallery: array<int, array{url: string, caption: ?string, width: int, height: int}>, team: array<int, array{name: string, role: string, title: ?string, bio: ?string, photo_url: ?string}>}
     */
    private function presentMedia(Location $location): array
    {
        $media = PracticeMedia::withoutTenantScope()
            ->where('organization_id', $location->organization_id)
            ->where('location_id', $location->id)
            ->orderBy('sort')
            ->get();
        $first = fn (string $kind): ?PracticeMedia => $media->first(fn (PracticeMedia $m): bool => $m->kind === $kind && $m->location_id === $location->id);

        $members = PracticeTeamMember::withoutTenantScope()
            ->where('organization_id', $location->organization_id)
            ->where(fn ($q) => $q->where('location_id', $location->id)->orWhereNull('location_id'))
            ->where('public', true)
            ->orderBy('sort')
            ->get();

        return [
            'description' => $location->description,
            'logo_url' => $first('logo')?->url(),
            'cover_url' => $first('cover')?->url(),
            'gallery' => $media->filter(fn (PracticeMedia $m): bool => $m->kind === 'gallery' && $m->location_id === $location->id)
                ->map(fn (PracticeMedia $m): array => ['url' => $m->url(), 'caption' => $m->caption, 'width' => $m->width, 'height' => $m->height])->values()->all(),
            'team' => $members->map(function (PracticeTeamMember $t) use ($media): array {
                $photo = $media->first(fn (PracticeMedia $m): bool => $m->kind === 'team' && $m->team_member_id === $t->id);

                return ['name' => $t->display_name, 'role' => $t->role, 'title' => $t->title, 'bio' => $t->short_bio, 'photo_url' => $photo?->url()];
            })->values()->all(),
        ];
    }

    /**
     * @return array{average: float, count: int, items: list<array{rating: int, comment: ?string, published_at: ?string}>}
     */
    private function presentReviews(Location $location): array
    {
        /** @var list<object{rating: int, comment: ?string, published_at: ?string}> $rows */
        $rows = DB::select(
            <<<'SQL'
                SELECT rv.rating, rv.comment, rv.published_at
                FROM reviews rv
                JOIN appointments ap ON ap.id = rv.appointment_id
                WHERE ap.location_id = ? AND rv.status = 'published'
                ORDER BY rv.published_at DESC
                SQL,
            [$location->id],
        );

        $items = array_map(static fn (object $row): array => [
            'rating' => (int) $row->rating,
            'comment' => $row->comment,
            'published_at' => $row->published_at,
        ], $rows);

        $count = count($items);
        $average = $count > 0 ? round(array_sum(array_column($items, 'rating')) / $count, 2) : 0.0;

        return ['average' => $average, 'count' => $count, 'items' => $items];
    }
}

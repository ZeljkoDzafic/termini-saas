<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Models\Location;
use App\Models\LocationLanguage;
use App\Models\PublicProfile;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gradi marketplace indeks ISKLJUCIVO od javnih podataka (ARCHITECTURE.md "Kes i pretraga":
 * "Marketplace indeks sadrzi samo javne podatke", `spec.md` US-09).
 *
 * Namjerno referencira SAMO: `locations`, `public_profiles`, `location_languages`. Nijedna
 * klinicka, pacijentska ni interna administrativna tabela (encounters, clinical_notes,
 * conditions, observations, medications, procedures, tooth_events, treatment_plans, allergies,
 * triage_assessments, organization_patient_records, patient_identities, access_audit_logs) se
 * NIGDJE ne dodiruje — tests/Feature/Marketplace/PublicProfileTest.php ovo dokazuje negativnim
 * testom nad strukturom vracenog indeksnog zapisa.
 *
 * Namjerno BEZ Eloquent whereHas()/with() nad LocationLanguage/PublicProfile: oba modela
 * koriste BelongsToTenant, a relacijski/eager-load put uvijek prolazi kroz newQuery() tog
 * modela i primjenjuje tenant scope, sto puca bez TenantContext-a u ovom anonimnom, cross-tenant
 * javnom kontekstu. Zato se ovdje koristi eksplicitni whereExists() nad query builderom (bez
 * Eloquent modela) i posebni whereIn()/withoutTenantScope() upiti umjesto with()/whereHas().
 */
final readonly class SearchIndexer
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function buildIndex(?string $city = null): Collection
    {
        $query = Location::withoutTenantScope()
            ->where('public_listed', true)
            ->whereExists(function (Builder $sub): void {
                $sub->select(DB::raw(1))
                    ->from('public_profiles')
                    ->whereColumn('public_profiles.location_id', 'locations.id')
                    ->where('public_profiles.published', true);
            });

        if ($city !== null) {
            $query->where('city', 'ILIKE', $city);
        }

        $locations = $query->get();
        $locationIds = $locations->pluck('id');

        /** @var Collection<int|string, Collection<int, LocationLanguage>> $languagesByLocation */
        $languagesByLocation = LocationLanguage::withoutTenantScope()
            ->whereIn('location_id', $locationIds)
            ->get(['location_id', 'language_code'])
            ->groupBy('location_id');

        $profilesByLocation = PublicProfile::withoutTenantScope()
            ->whereIn('location_id', $locationIds)
            ->where('published', true)
            ->get()
            ->keyBy('location_id');

        return $locations->map(fn (Location $location): array => $this->toIndexEntry(
            $location,
            $languagesByLocation->get($location->id, collect()),
            $profilesByLocation->get($location->id),
        ));
    }

    /**
     * @param  Collection<int, LocationLanguage>  $languages
     * @return array<string, mixed>
     */
    private function toIndexEntry(Location $location, Collection $languages, ?PublicProfile $profile): array
    {
        return [
            'location_id' => $location->id,
            'name' => $location->name,
            'city' => $location->city,
            'public_slug' => $location->public_slug,
            'emergency_capable' => $location->emergency_capable,
            // $profile je stvarno nullable (?PublicProfile parametar) — PHPStan-ov
            // "nullsafe.neverNull" ovdje je poznati lazno-pozitivan obrazac za `?->x ?? default`
            // koji se javlja bez obzira na stvarnu nullability lijeve strane (isti obrazac u
            // TrustSignalsService::forProvider() i PublicProfileService::presentProvider()).
            // @phpstan-ignore-next-line nullsafe.neverNull
            'headline' => $profile?->headline ?? [],
            // @phpstan-ignore-next-line nullsafe.neverNull
            'description' => $profile?->description ?? [],
            'language_codes' => $languages->pluck('language_code')->values()->all(),
        ];
    }
}

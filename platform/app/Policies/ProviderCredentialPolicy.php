<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\ProviderCredential;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * tasks.md T108 — isti obrazac (i ISTO obrazloženje) kao App\Policies\ProviderLanguagePolicy i
 * ProviderEducationPolicy: certifikati/članstva stomatologa su profesionalna informacija, ne
 * klinički/pacijentski podatak, pa EvaluatesAccess ovdje ne odgovara — samo osoblje sa AKTIVNIM
 * `owner_admin` članstvom smije upravljati credential-ima stomatologa.
 *
 * `provider_credentials` NEMA organization_id (Provider je globalni identitet, data-model.md
 * "Tri nivoa identiteta") — `hasOwnerAdminRole` sam po sebi NIJE dovoljan za view/update/delete
 * pojedinačnog zapisa, jer bi to dozvolilo bilo kom owner_admin-u BILO KOJE organizacije da
 * upravlja credential-ima BILO KOG stomatologa na platformi (curenje preko globalnog identiteta,
 * Ustav §3). Dodatna provjera `hasActiveEngagement()` zahtijeva da taj stomatolog ima AKTIVAN
 * App\Models\ProviderEngagement baš u trenutnoj (acting) organizaciji — isti kriterij i ISTI
 * obrazac koda kao ProviderCredentialResource::getEloquentQuery() /
 * Schemas\ProviderCredentialForm Select opcije, tako da Filament forma i policy nikad ne mogu
 * odobriti različite stvari.
 *
 * NAPOMENA za javnu stranu: da li je credential javno vidljiv (public = true I verifikovan) NIJE
 * pitanje ove policy nego App\Domain\Identity\CredentialVisibility — policy odlučuje ko smije
 * UPRAVLJATI zapisom u Practice panelu, CredentialVisibility šta smije IZAĆI na javni profil.
 *
 * `ProviderEngagement::query()` ovdje ne zaobilazi tenant scope (nema withoutTenantScope) — oslanja
 * se na to da je TenantContext već postavljen na organizationId koji je upravo provjeren, pa
 * ProviderEngagement::BelongsToTenant global scope sam filtrira na tu organizaciju.
 */
final class ProviderCredentialPolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, ProviderCredential $providerCredential): bool
    {
        return $this->canManage($user, $providerCredential->provider_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, ProviderCredential $providerCredential): bool
    {
        return $this->canManage($user, $providerCredential->provider_id);
    }

    public function delete(User $user, ProviderCredential $providerCredential): bool
    {
        return $this->canManage($user, $providerCredential->provider_id);
    }

    private function canManage(User $user, string $providerId): bool
    {
        $organizationId = $this->actingOrganizationId();

        if ($organizationId === null || ! $this->hasOwnerAdminRole($user, $organizationId)) {
            return false;
        }

        return $this->hasActiveEngagement($providerId);
    }

    private function hasActiveEngagement(string $providerId): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return ProviderEngagement::query()
            ->where('provider_id', $providerId)
            ->where('starts_on', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
            })
            ->exists();
    }

    private function hasOwnerAdminRole(User $user, ?string $organizationId): bool
    {
        if ($organizationId === null) {
            // Ustav §3: bez tenant konteksta nema autorizovanog pristupa.
            return false;
        }

        return in_array(Role::OwnerAdmin, $this->membershipChecker->activeRoles($user, $organizationId), true);
    }

    private function actingOrganizationId(): ?string
    {
        return app(TenantContext::class)->id();
    }

    /**
     * Filament bulk akciju autorizuje IMENOM `deleteAny`; nedostajuca metoda je do
     * strictAuthorization() znacila fail-open (interni review 2026-08-04). Ogledalno
     * prati delete(), samo bez konkretnog reda.
     */
    public function deleteAny(User $user): bool
    {
        // canManage() trazi providerId, a bulk akcija nema konkretan red. Provjerava se
        // SAMO organizacijski dio (owner_admin u aktivnom tenantu); provjera aktivnog
        // angazmana po pruzaocu ostaje na per-record delete(), a Filament ionako gradi
        // upit kroz tenant-scoped getEloquentQuery().
        $organizationId = $this->actingOrganizationId();

        return $organizationId !== null && $this->hasOwnerAdminRole($user, $organizationId);
    }
}

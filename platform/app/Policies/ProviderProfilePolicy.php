<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\ProviderEngagement;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * ProviderProfile je globalni zapis (nema organization_id — vidi model klasni komentar), pa se
 * "koja organizacija smije upravljati kojim profilom" ne može provjeriti preko organization_id na
 * samom zapisu (kao LocationPolicy) — provjerava se da korisnik ima AKTIVNO `owner_admin`
 * članstvo U TRENUTNOM tenant kontekstu I da taj kontekst ima AKTIVAN
 * App\Models\ProviderEngagement sa stomatologom kome profil pripada (isti uslov kao
 * App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource::getEloquentQuery).
 *
 * `ProviderEngagement::query()` ovdje ne zaobilazi tenant scope (nema withoutTenantScope) — oslanja
 * se na to da je TenantContext već postavljen na organizationId koji je upravo provjeren, pa
 * ProviderEngagement::BelongsToTenant global scope sam filtrira na tu organizaciju.
 */
final class ProviderProfilePolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, ProviderProfile $profile): bool
    {
        return $this->canManage($user, $profile->provider_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, ProviderProfile $profile): bool
    {
        return $this->canManage($user, $profile->provider_id);
    }

    public function delete(User $user, ProviderProfile $profile): bool
    {
        // Globalni zapis dijele sve organizacije koje angažuju tog stomatologa — brisanje iz
        // jednog tenant konteksta se namjerno ne dozvoljava.
        return false;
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
}

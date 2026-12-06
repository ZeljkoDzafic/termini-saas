<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\Location;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * Lokacije nisu klinicki/pacijentski podatak, pa EvaluatesAccess (AccessEvaluator formula sa
 * care_relationship/purpose) ovdje ne odgovara — tasks.md T101 trazi jednostavnije pravilo:
 * samo osoblje sa AKTIVNIM `owner_admin` clanstvom u organizaciji kojoj lokacija pripada smije
 * upravljati organizacionom strukturom (lokacije, stolice, oprema). Provjera ide direktno preko
 * TenantMembershipChecker (isti mehanizam kao ResolveTenant middleware), ne preko izmisljenog
 * novog naina provjere clanstva.
 */
final class LocationPolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, Location $location): bool
    {
        return $this->hasOwnerAdminRole($user, $location->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, Location $location): bool
    {
        return $this->hasOwnerAdminRole($user, $location->organization_id);
    }

    public function delete(User $user, Location $location): bool
    {
        return $this->hasOwnerAdminRole($user, $location->organization_id);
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
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\Resource;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * Isti obrazac kao LocationPolicy: stolice/sobe/oprema (db/schema.sql sekcija 04) nisu
 * pacijentski podatak, samo AKTIVNO `owner_admin` clanstvo u organizaciji kojoj resurs pripada
 * smije upravljati resursima (tasks.md T101).
 */
final class ResourcePolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, Resource $resource): bool
    {
        return $this->hasOwnerAdminRole($user, $resource->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, Resource $resource): bool
    {
        return $this->hasOwnerAdminRole($user, $resource->organization_id);
    }

    public function delete(User $user, Resource $resource): bool
    {
        return $this->hasOwnerAdminRole($user, $resource->organization_id);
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

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * ProviderEngagement je tenant-owned (ima svoj organization_id iako je izvediv preko provider_id
 * — vidi model), ali nije klinicki/pacijentski podatak, pa EvaluatesAccess (AccessEvaluator
 * formula sa care_relationship/purpose) ovdje ne odgovara — isti obrazac kao LocationPolicy
 * (tasks.md T102): samo osoblje sa AKTIVNIM `owner_admin` clanstvom u organizaciji kojoj angažman
 * pripada smije upravljati time koji stomatolog radi u toj ordinaciji.
 */
final class ProviderEngagementPolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, ProviderEngagement $engagement): bool
    {
        return $this->hasOwnerAdminRole($user, $engagement->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, ProviderEngagement $engagement): bool
    {
        return $this->hasOwnerAdminRole($user, $engagement->organization_id);
    }

    public function delete(User $user, ProviderEngagement $engagement): bool
    {
        return $this->hasOwnerAdminRole($user, $engagement->organization_id);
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

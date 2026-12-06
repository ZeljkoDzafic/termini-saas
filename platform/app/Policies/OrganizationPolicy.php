<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

/**
 * T005/T101: organizacije (tenant korijen) upravlja isključivo platform admin — ni jedan
 * organization_membership role ne smije kreirati/brisati organizaciju, samo je uređivati unutar
 * sopstvenih granica (to ide kroz Practice panel, ne ovaj policy).
 */
final class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->is_platform_admin;
    }

    public function create(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->is_platform_admin;
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->is_platform_admin;
    }

    /**
     * Filament bulk akciju autorizuje IMENOM `deleteAny`; nedostajuca metoda je do
     * strictAuthorization() znacila fail-open (interni review 2026-08-04). Ogledalno
     * prati delete(), samo bez konkretnog reda.
     */
    public function deleteAny(User $user): bool
    {
        return $user->is_platform_admin;
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SponsoredCampaign;
use App\Models\User;

/**
 * tasks.md T505: sponzorisane kampanje su komercijalni instrument koji platforma direktno
 * upravlja (za razliku od recenzija koje piše pacijent) — isti "samo platform admin" obrazac kao
 * App\Policies\OrganizationPolicy, ne owner_admin članstvo (ordinacija ne kupuje sponzorstvo sama
 * kroz Practice panel u ovom obimu, T505 traži platformsku administraciju).
 */
final class SponsoredCampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function view(User $user, SponsoredCampaign $sponsoredCampaign): bool
    {
        return $user->is_platform_admin;
    }

    public function create(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function update(User $user, SponsoredCampaign $sponsoredCampaign): bool
    {
        return $user->is_platform_admin;
    }

    public function delete(User $user, SponsoredCampaign $sponsoredCampaign): bool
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

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Authorization\Role;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * tenant_membership faktor formule pristupa (docs/security/SECURITY-PRIVACY.md). Provjerava
 * organization_memberships direktno (bez BelongsToTenant — vidi komentar u modelu) tako da radi
 * i PRIJE nego je TenantContext postavljen (ResolveTenant middleware) i nezavisno od njega
 * (AccessEvaluator provjerava proizvoljan (user, organizacija) par, ne nužno trenutni tenant).
 */
final class TenantMembershipChecker
{
    public function hasActiveMembership(User $user, string $organizationId, ?CarbonInterface $asOf = null): bool
    {
        return $this->activeRoles($user, $organizationId, $asOf) !== [];
    }

    /**
     * @return list<Role>
     */
    public function activeRoles(User $user, string $organizationId, ?CarbonInterface $asOf = null): array
    {
        $today = ($asOf ?? Carbon::now())->toDateString();

        /** @var list<string> $roleStrings */
        $roleStrings = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->pluck('role')
            ->all();

        $roles = [];
        foreach ($roleStrings as $roleString) {
            $role = Role::tryFrom($roleString);

            // Nepoznata vrijednost role (typo, stara/uklonjena uloga) se namjerno ignoriše
            // umjesto da baci izuzetak — fail-closed za TU ulogu, ne za cijeli zahtjev.
            if ($role instanceof Role) {
                $roles[] = $role;
            }
        }

        return $roles;
    }
}

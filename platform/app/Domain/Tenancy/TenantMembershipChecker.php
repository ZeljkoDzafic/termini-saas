<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\CrossTenantAccess;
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

        // Clanstva se citaju PRIJE konteksta biznisa (ResolveTenant) i za proizvoljan (korisnik, biznis) par: RLS politika `user_own_read` dopusta korisniku
        // samo VLASTITA clanstva (`termini.user_id`), pa provjera ne daje uvid u tudja.
        /** @var list<string> $roleStrings */
        $roleStrings = CrossTenantAccess::forUser($user->id, static fn (): array => OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->pluck('role')
            ->all());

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

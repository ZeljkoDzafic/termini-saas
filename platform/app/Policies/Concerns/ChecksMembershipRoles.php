<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * Policy osnova za biznis-podatke bez klinickog sadrzaja (marketing, CRM, inventar): pristup po
 * aktivnoj ulozi u tekucem tenantu. Bez tenant konteksta ili za red drugog biznisa odgovor je uvijek
 * "ne" (Ustav §3) — RLS je druga linija odbrane, ovo je prva.
 */
trait ChecksMembershipRoles
{
    /**
     * @param  list<Role>  $roles
     */
    private function has(User $user, array $roles, ?string $organizationId = null): bool
    {
        $org = app(TenantContext::class)->id();

        if ($org === null || ($organizationId !== null && $organizationId !== $org)) {
            return false;
        }

        $active = array_map(static fn (Role $r): string => $r->value, app(TenantMembershipChecker::class)->activeRoles($user, $org));

        return array_intersect($active, array_map(static fn (Role $r): string => $r->value, $roles)) !== [];
    }
}

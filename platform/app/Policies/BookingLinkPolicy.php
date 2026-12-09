<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\BookingLink;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * Kratki linkovi i QR kodovi su marketing, ne klijentski podatak: vide ih svi koji rade u biznisu,
 * a prave i mijenjaju vlasnik i recepcija. Brisanja nema: link se gasi (`active`), jer je QR
 * mozda vec odstampan i broj klikova/rezervacija ostaje istorija.
 */
final class BookingLinkPolicy
{
    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception, Role::Finance];

    private const array MANAGE = [Role::OwnerAdmin, Role::Reception];

    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, BookingLink $link): bool
    {
        return $this->has($user, self::VIEW, $link->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, BookingLink $link): bool
    {
        return $this->has($user, self::MANAGE, $link->organization_id);
    }

    public function delete(User $user, BookingLink $link): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    /**
     * @param  list<Role>  $roles
     */
    private function has(User $user, array $roles, ?string $organizationId = null): bool
    {
        $org = app(TenantContext::class)->id();

        if ($org === null || ($organizationId !== null && $organizationId !== $org)) {
            return false;
        }

        return array_intersect(array_map(fn (Role $r): string => $r->value, $this->membershipChecker->activeRoles($user, $org)), array_map(fn (Role $r): string => $r->value, $roles)) !== [];
    }
}

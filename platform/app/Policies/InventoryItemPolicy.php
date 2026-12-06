<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\InventoryItem;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * Inventar nije klinicki podatak: vide ga i evidentiraju potrosnju svi koji rade u ordinaciji
 * (vlasnik, stomatolog, sestra/asistent, recepcija, finansije). Sifarnik (novi artikal, izmjena)
 * vode vlasnik, sestra/asistent i recepcija. Brisanje nema: artikal se deaktivira (dnevnik ostaje).
 */
final class InventoryItemPolicy
{
    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception, Role::Finance];

    private const array MANAGE = [Role::OwnerAdmin, Role::HygienistAssistant, Role::Reception];

    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, InventoryItem $item): bool
    {
        return $this->has($user, self::VIEW, $item->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, InventoryItem $item): bool
    {
        return $this->has($user, self::MANAGE, $item->organization_id);
    }

    /** Evidentiranje prijema/potrosnje/popisa. */
    public function move(User $user, InventoryItem $item): bool
    {
        return $this->has($user, self::VIEW, $item->organization_id);
    }

    public function delete(User $user, InventoryItem $item): bool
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

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClientSegment;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Segmenti klijenata (osnova za masovne obavijesti): vlasnik i recepcija ih prave i koriste.
 */
final class ClientSegmentPolicy
{
    use ChecksMembershipRoles;

    private const array ROLES = [Role::OwnerAdmin, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::ROLES);
    }

    public function view(User $user, ClientSegment $segment): bool
    {
        return $this->has($user, self::ROLES, $segment->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::ROLES);
    }

    public function update(User $user, ClientSegment $segment): bool
    {
        return $this->has($user, self::ROLES, $segment->organization_id);
    }

    public function delete(User $user, ClientSegment $segment): bool
    {
        return $this->has($user, self::ROLES, $segment->organization_id);
    }

    public function deleteAny(User $user): bool
    {
        return $this->has($user, self::ROLES);
    }
}

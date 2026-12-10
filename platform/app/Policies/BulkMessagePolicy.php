<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BulkMessage;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Masovne obavijesti: vlasnik i recepcija ih prave i pregledaju. Poslana obavijest se ne mijenja ni brise (trag).
 */
final class BulkMessagePolicy
{
    use ChecksMembershipRoles;

    private const array VIEW = [Role::OwnerAdmin, Role::Reception];

    private const array MANAGE = [Role::OwnerAdmin, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, BulkMessage $record): bool
    {
        return $this->has($user, self::VIEW, $record->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, BulkMessage $record): bool
    {
        return false;
    }

    public function delete(User $user, BulkMessage $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

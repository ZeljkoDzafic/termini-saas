<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MessageTemplate;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Sabloni poruka: vide ih svi koji odgovaraju klijentima, vode ih vlasnik i recepcija.
 */
final class MessageTemplatePolicy
{
    use ChecksMembershipRoles;

    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    private const array MANAGE = [Role::OwnerAdmin, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, MessageTemplate $record): bool
    {
        return $this->has($user, self::VIEW, $record->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, MessageTemplate $record): bool
    {
        return $this->has($user, self::MANAGE, $record->organization_id);
    }

    public function delete(User $user, MessageTemplate $record): bool
    {
        return $this->has($user, self::MANAGE, $record->organization_id);
    }

    public function deleteAny(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }
}

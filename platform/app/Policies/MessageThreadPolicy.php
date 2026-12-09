<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MessageThread;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Prepiska uz termin: sve osoblje koje radi sa klijentima ga vidi i odgovara (razgovor se zatvara/otvara kroz update); brisanja nema (trag).
 */
final class MessageThreadPolicy
{
    use ChecksMembershipRoles;

    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    private const array MANAGE = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, MessageThread $record): bool
    {
        return $this->has($user, self::VIEW, $record->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, MessageThread $record): bool
    {
        return $this->has($user, self::MANAGE, $record->organization_id);
    }

    public function delete(User $user, MessageThread $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

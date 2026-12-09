<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WaitlistEntry;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Lista cekanja: pregled svo osoblje koje radi sa klijentima, uklanjanje sa liste vlasnik i recepcija.
 * Ulasci se ne brisu fizicki (status cancelled).
 */
final class WaitlistEntryPolicy
{
    use ChecksMembershipRoles;

    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, WaitlistEntry $entry): bool
    {
        return $this->has($user, self::VIEW, $entry->organization_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WaitlistEntry $entry): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception], $entry->organization_id);
    }

    public function delete(User $user, WaitlistEntry $entry): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

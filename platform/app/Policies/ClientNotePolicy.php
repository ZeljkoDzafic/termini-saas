<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClientNote;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Interne biljeske o klijentu (sifrovane, mogu sadrzavati licne podatke): vide ih i pisu osoblje koje
 * radi sa klijentima (vlasnik, osoblje, asistent, recepcija) — ne finansije. Biljeska se ne mijenja
 * ni brise (trag); ispravka je nova biljeska.
 */
final class ClientNotePolicy
{
    use ChecksMembershipRoles;

    private const array ROLES = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::ROLES);
    }

    public function view(User $user, ClientNote $note): bool
    {
        return $this->has($user, self::ROLES, $note->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::ROLES);
    }

    public function update(User $user, ClientNote $note): bool
    {
        return false;
    }

    public function delete(User $user, ClientNote $note): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

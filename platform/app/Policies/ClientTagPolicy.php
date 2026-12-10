<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClientTag;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Oznake klijenata: svo osoblje koje radi sa klijentima ih vidi i dodjeljuje, a katalog oznaka
 * (nova, izmjena, brisanje) vode vlasnik i recepcija.
 */
final class ClientTagPolicy
{
    use ChecksMembershipRoles;

    public function viewAny(User $user): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception]);
    }

    public function view(User $user, ClientTag $tag): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception], $tag->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception]);
    }

    public function update(User $user, ClientTag $tag): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception], $tag->organization_id);
    }

    public function delete(User $user, ClientTag $tag): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception], $tag->organization_id);
    }

    public function deleteAny(User $user): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception]);
    }
}

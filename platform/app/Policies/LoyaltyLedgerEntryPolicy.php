<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LoyaltyLedgerEntry;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Dnevnik bodova lojalnosti: pregled vlasnik, recepcija i finansije; rucna dodjela/unovcenje
 * vlasnik i recepcija. Dnevnik je samo za dopisivanje (DB trigger), pa nema izmjene ni brisanja.
 */
final class LoyaltyLedgerEntryPolicy
{
    use ChecksMembershipRoles;

    public function viewAny(User $user): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception, Role::Finance, Role::Dentist, Role::HygienistAssistant]);
    }

    public function view(User $user, LoyaltyLedgerEntry $entry): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception, Role::Finance, Role::Dentist, Role::HygienistAssistant], $entry->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception]);
    }

    public function update(User $user, LoyaltyLedgerEntry $entry): bool
    {
        return false;
    }

    public function delete(User $user, LoyaltyLedgerEntry $entry): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

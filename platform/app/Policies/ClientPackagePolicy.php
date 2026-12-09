<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClientPackage;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Prodani paket klijentu (T-09): citanje billing.read; prodaja, iskoristenje, korekcija i otkazivanje billing.manage, iskljucivo kroz PackageService. Nema rucnog kreiranja ni brisanja: dnevnik ostaje.
 */
final class ClientPackagePolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, ClientPackage $record): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ClientPackage $record): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, ClientPackage $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

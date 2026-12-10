<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServicePackage;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Ponuda paketa (T-09): citanje billing.read, kreiranje i izmjena billing.manage. Ponuda se ne brise nego deaktivira, jer je prodani paketi referenciraju.
 */
final class ServicePackagePolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, ServicePackage $record): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function update(User $user, ServicePackage $record): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, ServicePackage $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

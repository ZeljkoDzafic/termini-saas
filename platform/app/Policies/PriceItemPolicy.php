<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PriceItem;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Spec 002 PX-04. Citanje: billing.read (owner_admin, finance). Pisanje: billing.manage.
 * Stavka cjenovnika se ne brise (racuni je referenciraju) nego deaktivira (`active = false`).
 */
final class PriceItemPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, PriceItem $priceItem): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function update(User $user, PriceItem $priceItem): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, PriceItem $priceItem): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

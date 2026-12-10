<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CommissionRule;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Pravila provizija i obracun: citanje i izmjena billing.manage (osjetljivi podaci o zaradi osoblja).
 * Pravilo se ne brise nego deaktivira.
 */
final class CommissionRulePolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function view(User $user, CommissionRule $record): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function update(User $user, CommissionRule $record): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, CommissionRule $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

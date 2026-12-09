<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Voucher;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Poklon bon (T-09): citanje billing.read; izdavanje, iskoristenje i otkazivanje billing.manage, iskljucivo kroz VoucherService. Bon se ne brise: dnevnik transakcija ostaje.
 */
final class VoucherPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, Voucher $record): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function update(User $user, Voucher $record): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, Voucher $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

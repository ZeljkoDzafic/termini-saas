<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Spec 002 PX-04. Citanje: billing.read (owner_admin, finance). Pisanje: billing.manage.
 * Uplata se ne mijenja ni brise; povrat ide kroz PaymentService::refund().
 */
final class PaymentPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function update(User $user, Payment $payment): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

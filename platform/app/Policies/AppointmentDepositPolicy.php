<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AppointmentDeposit;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Depozit je finansijski zapis termina: citanje billing.read (vlasnik, finansije), povrat i zadrzavanje
 * billing.manage. Depozit nastaje iskljucivo kroz online rezervaciju (DepositService) i nikad se ne
 * brise ni rucno ne kreira.
 */
final class AppointmentDepositPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function view(User $user, AppointmentDeposit $deposit): bool
    {
        return $this->decide($user, Permission::BillingRead, Purpose::Billing);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AppointmentDeposit $deposit): bool
    {
        return $this->decide($user, Permission::BillingManage, Purpose::Billing);
    }

    public function delete(User $user, AppointmentDeposit $deposit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

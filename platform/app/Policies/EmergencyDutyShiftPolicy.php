<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmergencyDutyShift;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

// db/schema.sql sekcija 06. Nije vezano za konkretnog pacijenta (record_scope: scheduling).
final class EmergencyDutyShiftPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::DutyManage, Purpose::Scheduling);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::DutyManage, Purpose::Scheduling);
    }

    public function update(User $user, EmergencyDutyShift $shift): bool
    {
        return $this->decide($user, Permission::DutyManage, Purpose::Scheduling);
    }

    public function delete(User $user, EmergencyDutyShift $shift): bool
    {
        return $this->decide($user, Permission::DutyManage, Purpose::Scheduling);
    }

    /**
     * Filament bulk akciju autorizuje IMENOM `deleteAny`; nedostajuca metoda je do
     * strictAuthorization() znacila fail-open (interni review 2026-08-04). Ogledalno
     * prati delete(), samo bez konkretnog reda.
     */
    public function deleteAny(User $user): bool
    {
        return $this->decide($user, Permission::DutyManage, Purpose::Scheduling);
    }
}

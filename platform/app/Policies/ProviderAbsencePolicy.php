<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProviderAbsence;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 03. Odsustvo stomatologa nije vezano za konkretnog pacijenta
 * (record_scope: scheduling) — isti obrazac kao LocationClosurePolicy/EmergencyDutyShiftPolicy.
 * Namjerno koristi Permission::ClosureManage: odsustvo, kao i zatvaranje lokacije, blokira
 * dostupnost (App\Domain\Availability\AbsenceService/CrossPracticeBusyMask), za razliku od
 * Permission::DutyManage koje je specificno za dezurne smjene (App\Domain\Emergency).
 */
final class ProviderAbsencePolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::ClosureManage, Purpose::Scheduling);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClosureManage, Purpose::Scheduling);
    }

    public function update(User $user, ProviderAbsence $absence): bool
    {
        return $this->decide($user, Permission::ClosureManage, Purpose::Scheduling);
    }

    public function delete(User $user, ProviderAbsence $absence): bool
    {
        return $this->decide($user, Permission::ClosureManage, Purpose::Scheduling);
    }

    /**
     * Filament bulk akciju autorizuje IMENOM `deleteAny`; nedostajuca metoda je do
     * strictAuthorization() znacila fail-open (interni review 2026-08-04). Ogledalno
     * prati delete(), samo bez konkretnog reda.
     */
    public function deleteAny(User $user): bool
    {
        return $this->decide($user, Permission::ClosureManage, Purpose::Scheduling);
    }
}

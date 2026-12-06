<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrganizationPatientRecord;
use App\Models\PatientIntake;
use App\Models\User;

/**
 * Samoprijave (spec 002 PX-16): vidi ih i obradjuje ko smije otvarati kartone pacijenata u
 * ordinaciji (OrganizationPatientRecordPolicy::create). Zahtjev nastaje samo javnom formom.
 */
final class PatientIntakePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('create', OrganizationPatientRecord::class);
    }

    public function view(User $user, PatientIntake $intake): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, PatientIntake $intake): bool
    {
        return $this->viewAny($user) && $intake->status === 'pending';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, PatientIntake $intake): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

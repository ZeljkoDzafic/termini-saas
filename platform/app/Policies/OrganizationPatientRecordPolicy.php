<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrganizationPatientRecord;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 05 — lokalni karton (ADR-0002). Osnovni administrativni podaci o
 * pacijentu unutar jedne ordinacije (record_scope: administrative, ne clinical).
 */
final class OrganizationPatientRecordPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::PatientRead, Purpose::Treatment);
    }

    public function view(User $user, OrganizationPatientRecord $record): bool
    {
        return $this->decide($user, Permission::PatientRead, Purpose::Treatment, $record->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::PatientWrite, Purpose::Treatment);
    }

    public function update(User $user, OrganizationPatientRecord $record): bool
    {
        return $this->decide($user, Permission::PatientWrite, Purpose::Treatment, $record->patientIdentity);
    }

    /**
     * Brisanje nije predvidjeno za ovaj resurs; eksplicitan false umjesto
     * nedostajuce metode (Filament fail-open, interni review 2026-08-04).
     */
    public function deleteAny(User $user): bool
    {
        return false;
    }
}

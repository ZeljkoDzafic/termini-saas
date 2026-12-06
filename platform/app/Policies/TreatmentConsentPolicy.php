<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TreatmentConsent;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Saglasnosti za zahvat (spec 002 PX-17): klinicki dokument. Citanje = ClinicalRead, izrada =
 * ClinicalSign; pojedinacni zapis se provjerava uz pacijenta (odnos lijecenja / saglasnost),
 * isto kao ToothEventPolicy. Potpisana se ne mijenja niti brise (i baza to odbija).
 */
final class TreatmentConsentPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment);
    }

    public function view(User $user, TreatmentConsent $consent): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $consent->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, TreatmentConsent $consent): bool
    {
        return false;
    }

    public function delete(User $user, TreatmentConsent $consent): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

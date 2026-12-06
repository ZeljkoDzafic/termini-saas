<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Clinical\Patient\GuardianshipService;
use App\Models\Guardianship;
use App\Models\User;

/**
 * T405 — pitanje ovdje NIJE ordinacijska formula pristupa (EvaluatesAccess/AccessEvaluator:
 * tenant_membership ∧ role_permission ∧ care_relationship ∧ purpose ∧ record_scope), vec "moze
 * li OVAJ user djelovati kao staratelj za OVOG zavisnog pacijenta upravo sada" — staratelj nije
 * clan tenant organizacije, staratelj-zavisnik je globalni odnos izmedju dva platformska
 * identiteta (vidi Guardianship model docblock).
 *
 * Datumska logika (valid_range) namjerno ostaje u GuardianshipService::canAccess() — ovaj policy
 * je tanak sloj koji (a) provjerava da $user STVARNO JESTE staratelj u datom redu i (b) delegira
 * vremensku provjeru, umjesto da duplira bilo koje od to dvoje (isti princip kao EvaluatesAccess
 * koji delegira na AccessEvaluator).
 */
final class GuardianshipPolicy
{
    public function __construct(private readonly GuardianshipService $guardianshipService) {}

    public function view(User $user, Guardianship $guardianship): bool
    {
        return $this->isGuardian($user, $guardianship) && $this->guardianshipService->canAccess($guardianship);
    }

    public function update(User $user, Guardianship $guardianship): bool
    {
        return $this->isGuardian($user, $guardianship) && $this->guardianshipService->canAccess($guardianship);
    }

    /**
     * schema.sql CHECK garantuje tacno jedno od (guardian_patient_identity_id, guardian_user_id) —
     * provjerava se ono koje je popunjeno na ovom redu.
     */
    private function isGuardian(User $user, Guardianship $guardianship): bool
    {
        if ($guardianship->guardian_user_id !== null) {
            return $guardianship->guardian_user_id === $user->id;
        }

        if ($guardianship->guardian_patient_identity_id !== null) {
            $guardianIdentity = $guardianship->guardianPatientIdentity;

            return $guardianIdentity !== null && $guardianIdentity->user_id === $user->id;
        }

        return false;
    }
}

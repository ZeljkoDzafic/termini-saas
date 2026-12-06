<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ConsentGrant;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 07. Ustav §2: saglasnost IZDAJE pacijent — izdavanje/opoziv granta je
 * pacijentski portal tok (tasks.md T4xx, van dosega T004). Ova policy pokriva isključivo stranu
 * organizacije-primaoca koja provjerava/čita grant koji joj je pacijent izdao; AccessEvaluator
 * care_relationship provjera ovdje ispravno "kruži" na sam grant koji se posmatra — ako je
 * grant aktivan i adresiran ovoj organizaciji, isti upit koji potvrđuje care_relationship ga
 * i pronalazi (vidi AccessEvaluator::evaluateCareRelationship).
 */
final class ConsentGrantPolicy
{
    use EvaluatesAccess;

    public function view(User $user, ConsentGrant $grant): bool
    {
        return $this->decide($user, Permission::PatientRead, Purpose::Treatment, $grant->patientIdentity);
    }
}

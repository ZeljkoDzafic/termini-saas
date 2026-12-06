<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LabOrder;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * Laboratorijski nalozi (spec 002 PX-18): klinicki dokument (zubi, upute). Pojedinacni nalog se
 * provjerava uz pacijenta (odnos lijecenja / saglasnost), isto kao ToothEventPolicy.
 */
final class LabOrderPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment);
    }

    public function view(User $user, LabOrder $order): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $order->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, LabOrder $order): bool
    {
        return ! in_array($order->status, ['delivered', 'cancelled'], true)
            && $this->decide($user, Permission::ClinicalSign, Purpose::Treatment, $order->patientIdentity);
    }

    public function delete(User $user, LabOrder $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

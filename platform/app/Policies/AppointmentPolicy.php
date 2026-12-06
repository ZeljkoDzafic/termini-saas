<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

// db/schema.sql sekcija 06.
final class AppointmentPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::AppointmentManage, Purpose::Scheduling);
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return $this->decide($user, Permission::AppointmentManage, Purpose::Scheduling, $appointment->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::AppointmentManage, Purpose::Scheduling);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $this->decide($user, Permission::AppointmentManage, Purpose::Scheduling, $appointment->patientIdentity);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->decide($user, Permission::AppointmentManage, Purpose::Scheduling, $appointment->patientIdentity);
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CalendarFeedToken;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

/**
 * Kalendar osoblja (ICS tokeni): pregled svo osoblje koje radi u biznisu, izdavanje i
 * opoziv/prekid samo vlasnik i recepcija. Nema fizickog brisanja (trag), ni izmjene polja.
 */
final class CalendarFeedTokenPolicy
{
    use ChecksMembershipRoles;

    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    private const array MANAGE = [Role::OwnerAdmin, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->has($user, self::VIEW);
    }

    public function view(User $user, CalendarFeedToken $record): bool
    {
        return $this->has($user, self::VIEW, $record->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->has($user, self::MANAGE);
    }

    public function update(User $user, CalendarFeedToken $record): bool
    {
        return $this->has($user, self::MANAGE, $record->organization_id);
    }

    public function delete(User $user, CalendarFeedToken $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

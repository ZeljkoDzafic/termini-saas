<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\NotificationLog;
use App\Models\User;

/**
 * Dnevnik obavjestenja preko svih ordinacija vidi samo platformski administrator; nema izmjene
 * ni brisanja (to je trag isporuke, ne radni podatak).
 */
final class NotificationLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin === true;
    }

    public function view(User $user, NotificationLog $log): bool
    {
        return $user->is_platform_admin === true;
    }
}

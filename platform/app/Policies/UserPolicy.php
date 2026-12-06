<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Lista korisnika u platformskom panelu: samo citanje, samo platformski administrator.
 * Nalozi se ne kreiraju ni brisu odavde (registracija, pozivnice i GDPR brisanje imaju svoje tokove).
 */
final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin === true;
    }

    public function view(User $user, User $model): bool
    {
        return $user->is_platform_admin === true;
    }
}

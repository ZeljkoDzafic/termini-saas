<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

/**
 * Pretplatama upravlja iskljucivo platformski admin (platform panel). Biznis svoj plan samo
 * CITA kroz EntitlementService (stranica "Plan i potrosnja"), nikad ne mijenja sam; nema ni
 * kreiranja ni brisanja kroz UI: pretplatu kreira registracija (SubscriptionService::startTrial).
 */
final class SubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function view(User $user, Subscription $subscription): bool
    {
        return $user->is_platform_admin;
    }

    public function update(User $user, Subscription $subscription): bool
    {
        return $user->is_platform_admin;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Subscription $subscription): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SubscriptionPayment;
use App\Models\User;

/**
 * Uplate pretplate platforme vidi i potvrdjuje iskljucivo platformski admin; nema kreiranja ni brisanja kroz UI
 * (nalog izdaje biznis kroz SubscriptionPaymentService::openManualOrder).
 */
final class SubscriptionPaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin === true;
    }

    public function view(User $user, SubscriptionPayment $payment): bool
    {
        return $user->is_platform_admin === true;
    }

    public function update(User $user, SubscriptionPayment $payment): bool
    {
        return $user->is_platform_admin === true;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, SubscriptionPayment $payment): bool
    {
        return false;
    }
}

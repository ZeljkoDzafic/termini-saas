<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

/**
 * tasks.md T504/T505 (moderacija): recenziju piše pacijent preko App\Domain\Marketplace\ReviewService
 * (van dosega ovog policy-ja — servis ne prolazi kroz Gate), ali SADRŽAJ recenzije se ne mijenja od
 * strane platforme (Ustav §1 analogija — ne diramo tuđe riječi). Platform admin smije samo mijenjati
 * `status` (moderacija: objavi/odbij/sakrij/vrati) — zato namjerno NEMA `create`/`delete` metoda:
 * Gate podrazumijevano odbija abilities bez odgovarajuće metode na policy klasi, pa Filament resurs
 * automatski ne nudi kreiranje ni brisanje.
 */
final class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin;
    }

    public function view(User $user, Review $review): bool
    {
        return $user->is_platform_admin;
    }

    public function update(User $user, Review $review): bool
    {
        return $user->is_platform_admin;
    }
}

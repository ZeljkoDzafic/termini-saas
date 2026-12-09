<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Review;
use App\Models\User;
use App\Policies\Concerns\ChecksMembershipRoles;
use App\Support\Authorization\Role;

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
    use ChecksMembershipRoles;

    /**
     * Biznis vidi recenzije SVOG biznisa (read-only) i smije odgovoriti i prijaviti; sakrivanje i
     * uklanjanje ostaju iskljucivo platformi.
     */
    private const array VIEW = [Role::OwnerAdmin, Role::Dentist, Role::HygienistAssistant, Role::Reception];

    public function viewAny(User $user): bool
    {
        return $this->isPlatformAdmin($user) || $this->has($user, self::VIEW);
    }

    public function view(User $user, Review $review): bool
    {
        return $this->isPlatformAdmin($user) || $this->has($user, self::VIEW, $review->organization_id);
    }

    public function update(User $user, Review $review): bool
    {
        return $this->isPlatformAdmin($user);
    }

    /** Javni odgovor biznisa na recenziju (vlasnik, recepcija). */
    public function reply(User $user, Review $review): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception], $review->organization_id);
    }

    /** Prijava recenzije platformi na provjeru. */
    public function flag(User $user, Review $review): bool
    {
        return $this->has($user, [Role::OwnerAdmin, Role::Reception], $review->organization_id);
    }

    /**
     * Korisnik ucitan bez kolone (ili tek kreiran) nije platform admin — fail-closed, bez izuzetka
     * zbog nedostajuceg atributa (ova policy se sada pita i iz Practice panela, ne samo Platform).
     */
    private function isPlatformAdmin(User $user): bool
    {
        // Sirova vrijednost iz atributa modela (kast bi bacio izuzetak za atribut koji nije ucitan).
        return filter_var($user->getAttributes()['is_platform_admin'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}

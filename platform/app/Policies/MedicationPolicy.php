<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Medication;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

// db/schema.sql sekcija 05. Isti obrazac kao AllergyPolicy.
final class MedicationPolicy
{
    use EvaluatesAccess;

    /**
     * Filament fail-open (interni security review, 2026-08-04): kad policy klasa POSTOJI ali NEMA
     * metodu koju Filament trazi, `get_authorization_response()` u vendoru ne pada na Gate (koji
     * bi odbio) nego vraca `Response::allow()`. Bez ovog `viewAny` je svaka `reception`/`finance`/
     * `auditor_dpo` uloga — kojoj RolePermissionMap eksplicitno oduzima ClinicalRead — mogla
     * otvoriti listu ovog resursa i procitati klinicki sadrzaj iz kolona tabele (Filament tabele
     * NE provjeravaju `view` po redu). Panel je uz ovo prebacen na strictAuthorization() da
     * nedostajuca metoda ubuduce baca izuzetak umjesto da tiho dozvoli.
     */
    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment);
    }

    public function view(User $user, Medication $medication): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $medication->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, Medication $medication): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment, $medication->patientIdentity);
    }

    /**
     * Klinicki zapis se NIKAD ne brise (Ustav §4) — isti obrazac kao ClinicalNotePolicy::delete().
     * Druga linija odbrane uz izostavljene Filament akcije: da neko kasnije doda DeleteAction ne
     * znajuci pravilo, Gate ga odbija. `deleteAny` je obavezan posebno, jer Filament bulk akciju
     * autorizuje TIM imenom, a nedostajuca metoda znaci fail-open (interni review 2026-08-04).
     */
    public function delete(User $user, Medication $medication): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

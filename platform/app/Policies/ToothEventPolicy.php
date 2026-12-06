<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicalRecordStatus;
use App\Models\ToothEvent;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

// db/schema.sql sekcija 05 — odontogram. Ustav §4: isti obrazac kao ClinicalNotePolicy.
final class ToothEventPolicy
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

    public function view(User $user, ToothEvent $toothEvent): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $toothEvent->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, ToothEvent $toothEvent): bool
    {
        $status = $toothEvent->getAttribute('record_status');

        if ($status === ClinicalRecordStatus::Signed || $status === ClinicalRecordStatus::Corrected) {
            return false;
        }

        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment, $toothEvent->patientIdentity);
    }
}

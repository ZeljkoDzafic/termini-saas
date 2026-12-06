<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicalRecordStatus;
use App\Models\ClinicalNote;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 05. Ustav §4: potpisana bilješka se ne mijenja — korekcija je NOVA
 * verzija sa supersedes_id, ne UPDATE postojećeg reda. Ta provjera ide PRIJE delegiranja na
 * AccessEvaluator jer nijedna kombinacija dozvola ne smije je zaobići.
 */
final class ClinicalNotePolicy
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

    public function view(User $user, ClinicalNote $note): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $note->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, ClinicalNote $note): bool
    {
        $status = $note->getAttribute('status');

        if ($status === ClinicalRecordStatus::Signed || $status === ClinicalRecordStatus::Corrected) {
            return false;
        }

        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment, $note->patientIdentity);
    }

    public function delete(User $user, ClinicalNote $note): bool
    {
        // Ustav §4: klinički zapis je verzionisan i auditabilan — nema brisanja, samo korekcija.
        return false;
    }
}

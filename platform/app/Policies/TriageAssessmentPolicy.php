<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TriageAssessment;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 06. Ustav §1: AI izlaz (output/urgency) se ne predstavlja kao dijagnoza
 * — ta provjera je posao prezentacionog sloja, ne policy-ja. Anonimna trijaža (organization_id
 * NULL) je van dosega tenant policy-ja po dizajnu (RLS je nikad ne vraća pod bilo kojim
 * tenant kontekstom — vidi komentar u modelu).
 */
final class TriageAssessmentPolicy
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

    public function view(User $user, TriageAssessment $assessment): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $assessment->patientIdentity);
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TreatmentPlanStatus;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 05 — plan terapije. Isti obrazac kao EncounterPolicy: plan terapije u
 * terminalnom statusu (App\Domain\Clinical\TreatmentPlan\TreatmentPlanService::ALLOWED_TRANSITIONS
 * mapira 'completed'/'cancelled' na praznu listu — nema izlaza iz tih stanja) se ne mijenja
 * direktnim update()-om preko Filament forme; sadržajna korekcija nakon što je plan potpisan ide
 * kroz TreatmentPlanService::revise() (novi red, supersedes_id), ne kroz ovu policy.
 */
final class TreatmentPlanPolicy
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

    public function view(User $user, TreatmentPlan $treatmentPlan): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $treatmentPlan->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment);
    }

    public function update(User $user, TreatmentPlan $treatmentPlan): bool
    {
        $status = $treatmentPlan->getAttribute('status');

        if ($status === TreatmentPlanStatus::Completed || $status === TreatmentPlanStatus::Cancelled) {
            return false;
        }

        return $this->decide($user, Permission::ClinicalSign, Purpose::Treatment, $treatmentPlan->patientIdentity);
    }
}

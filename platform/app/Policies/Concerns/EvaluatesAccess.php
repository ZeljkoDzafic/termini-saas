<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Authorization\AccessEvaluator;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Zajednička osnova za sve policy klase u app/Policies — svaka delegira na AccessEvaluator
 * umjesto da duplira formulu pristupa (tasks.md T004, Ustav §3).
 *
 * "Acting organization" je TRENUTNI tenant kontekst (postavljen od ResolveTenant middleware-a),
 * NE nužno organization_id reda koji se provjerava — upravo ta razlika omogućava legitiman
 * cross-tenant pristup kroz consent_grant (ADR-0002/ADR-0007): kad kontekst != vlasnik reda,
 * AccessEvaluator::evaluateCareRelationship traži aktivan grant umjesto sopstvenog odnosa.
 */
trait EvaluatesAccess
{
    /**
     * $patient prima Model (ne PatientIdentity) jer relacije poput ClinicalNote::patientIdentity()
     * nemaju generički PHPDoc (@return BelongsTo<PatientIdentity, self>) — modeli su van dosega
     * ovog taska (NE DIRAJ app/Models/**), pa Larastan vraća samo bazni Model|null tip. Suženje
     * na PatientIdentity se radi ovdje, na jednom mjestu, umjesto u svakom policy pozivu.
     */
    private function decide(User $user, Permission $permission, Purpose $purpose, ?Model $patient = null): bool
    {
        $organization = $this->actingOrganization();

        if (! $organization instanceof Organization) {
            // Ustav §3: bez tenant konteksta nema autorizovanog pristupa.
            return false;
        }

        $patientIdentity = $patient instanceof PatientIdentity ? $patient : null;

        return app(AccessEvaluator::class)
            ->evaluate($user, $organization, $permission, $purpose, $permission->defaultScope(), $patientIdentity)
            ->allowed;
    }

    private function actingOrganization(): ?Organization
    {
        $organizationId = app(TenantContext::class)->id();

        return $organizationId === null ? null : Organization::query()->find($organizationId);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Enums\ConsentStatus;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Tenancy\RunsInTenant;
use Illuminate\Support\Carbon;

/**
 * Implementira formulu pristupa iz docs/security/SECURITY-PRIVACY.md § "Model pristupa"
 * (Ustav §3):
 *
 *   allow = tenant_membership ∧ role_permission ∧ care_relationship ∧ purpose ∧ record_scope
 *
 * Svaki policy iz app/Policies delegira ovdje umjesto da duplira logiku (tasks.md T004).
 */
final class AccessEvaluator
{
    public function __construct(
        private readonly TenantMembershipChecker $membershipChecker,
    ) {}

    public function evaluate(
        User $user,
        Organization $organization,
        Permission $permission,
        Purpose $purpose,
        RecordScope $scope,
        ?PatientIdentity $patient = null,
    ): AccessDecision {
        $activeRoles = $this->membershipChecker->activeRoles($user, $organization->id);
        $tenantMembership = $activeRoles !== [];

        $rolePermission = $tenantMembership && $this->anyRoleHasPermission($activeRoles, $permission);
        $careRelationship = $this->evaluateCareRelationship($organization, $patient, $permission);
        $purposeAllowed = in_array($purpose, $permission->allowedPurposes(), true);
        $scopeAllowed = $scope === $permission->defaultScope();

        $allowed = $tenantMembership && $rolePermission && $careRelationship && $purposeAllowed && $scopeAllowed;

        return new AccessDecision(
            allowed: $allowed,
            reason: $this->describe($tenantMembership, $rolePermission, $careRelationship, $purposeAllowed, $scopeAllowed),
            tenantMembership: $tenantMembership,
            rolePermission: $rolePermission,
            careRelationship: $careRelationship,
            purpose: $purposeAllowed,
            recordScope: $scopeAllowed,
        );
    }

    /**
     * @param  list<Role>  $roles
     */
    private function anyRoleHasPermission(array $roles, Permission $permission): bool
    {
        foreach ($roles as $role) {
            if (RolePermissionMap::roleHasPermission($role, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * care_relationship faktor. Dozvole koje nisu vezane za konkretan karton (npr. audit.read,
     * closure.manage) nemaju šta da provjere — trivijalno prolaze. Za dozvole vezane za
     * pacijenta: prvo se provjerava da li ordinacija ima SOPSTVENI odnos sa pacijentom
     * (practice_relationships — ADR-0002 "lokalni karton"), a tek ako nema, da li postoji
     * aktivan consent_grant kojim je pacijent EKSPLICITNO dozvolio pristup baš ovoj organizaciji
     * (ADR-0002/ADR-0007: RLS namjerno ne pokriva consent_grants, provjera je isključivo ovdje).
     */
    private function evaluateCareRelationship(Organization $organization, ?PatientIdentity $patient, Permission $permission): bool
    {
        if (! $permission->isPatientScoped() || $patient === null) {
            return true;
        }

        // `practice_relationships` je pod RLS-om: provjera odnosa ide u kontekstu biznisa koji se provjerava (ne nuzno tekuceg).
        $hasOwnRelationship = RunsInTenant::run($organization->id, static fn (): bool => PracticeRelationship::withoutTenantScope()
            ->where('organization_id', $organization->id)
            ->where('patient_identity_id', $patient->id)
            ->where('status', 'active')
            ->exists());

        if ($hasOwnRelationship) {
            return true;
        }

        $now = Carbon::now();

        return ConsentGrant::query()
            ->where('patient_identity_id', $patient->id)
            ->where('recipient_organization_id', $organization->id)
            ->where('status', ConsentStatus::Active)
            ->where('valid_from', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('valid_until')->orWhere('valid_until', '>=', $now);
            })
            ->exists();
    }

    private function describe(
        bool $tenantMembership,
        bool $rolePermission,
        bool $careRelationship,
        bool $purpose,
        bool $recordScope,
    ): string {
        $failed = [];

        if (! $tenantMembership) {
            $failed[] = 'tenant_membership';
        }

        if (! $rolePermission) {
            $failed[] = 'role_permission';
        }

        if (! $careRelationship) {
            $failed[] = 'care_relationship';
        }

        if (! $purpose) {
            $failed[] = 'purpose';
        }

        if (! $recordScope) {
            $failed[] = 'record_scope';
        }

        return $failed === [] ? 'allowed' : 'denied: '.implode(', ', $failed);
    }
}

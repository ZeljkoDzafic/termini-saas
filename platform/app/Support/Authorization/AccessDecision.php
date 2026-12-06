<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * Rezultat formule pristupa (docs/security/SECURITY-PRIVACY.md):
 *   allow = tenant_membership ∧ role_permission ∧ care_relationship ∧ purpose ∧ record_scope.
 *
 * Drži svaki od pet faktora pojedinačno (ne samo konačan bool) jer ovo ide u audit log kao
 * context (Zadatak 4) — DPO/auditor mora vidjeti TAČNO koji faktor je oborio pristup, ne samo
 * da je odbijen.
 */
final readonly class AccessDecision
{
    public function __construct(
        public bool $allowed,
        public string $reason,
        public bool $tenantMembership,
        public bool $rolePermission,
        public bool $careRelationship,
        public bool $purpose,
        public bool $recordScope,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAuditContext(): array
    {
        return [
            'allowed' => $this->allowed,
            'reason' => $this->reason,
            'factors' => [
                'tenant_membership' => $this->tenantMembership,
                'role_permission' => $this->rolePermission,
                'care_relationship' => $this->careRelationship,
                'purpose' => $this->purpose,
                'record_scope' => $this->recordScope,
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * DTO za jedan audit događaj prije upisa u access_audit_logs (db/schema.sql sekcija 11).
 * Ustav §4: audit log je append-only i mora postojati za "login, neuspjelu autentikaciju,
 * čitanje kartona, export, upload/download, izmjenu, potpis, korekciju, grant/revoke,
 * break-glass, promjenu role i masovni upit" (docs/security/SECURITY-PRIVACY.md).
 */
final readonly class AuditEvent
{
    /**
     * @param  array<string, mixed>  $context  Ustav §7 / ARCHITECTURE.md: NIKAD anamneza, opis
     *                                         simptoma, token ni signed URL — AuditLogger::scrub()
     *                                         ovo čisti prije upisa, ali pozivalac ne bi trebao
     *                                         ni pokušati proslijediti takve podatke.
     */
    public function __construct(
        public string $action,
        public string $resourceType,
        public ?string $resourceId,
        public ?string $patientIdentityId,
        public ?string $purpose,
        public ?string $consentGrantId,
        public string $result,
        public array $context = [],
        public ?string $actorUserId = null,
        public ?string $actingOrganizationId = null,
    ) {}
}

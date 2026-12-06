<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Domain\Identity\CurrentUserContext;
use App\Enums\ConsentStatus;
use App\Models\ConsentGrant;
use App\Models\PatientIdentity;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Purpose;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * T403 — granularna saglasnost koju pacijent izdaje TACNO ODREDJENOJ primalac-organizaciji
 * (Ustav §2, ADR-0002/ADR-0007). `App\Models\ConsentGrant` vec postoji i namjerno nije
 * tenant-scoped (vidi njegov docblock); ovo je jedino mjesto u kodu koje SMIJE kreirati ili
 * opozvati red u toj tabeli. `App\Support\Authorization\AccessEvaluator::evaluateCareRelationship()`
 * samo CITA aktivne grantove pri svakom pristupu — taj kod se ovdje ne duplira niti mijenja.
 *
 * `grant()`/`revoke()` pisu audit dogadjaj (docs/security/SECURITY-PRIVACY.md § Audit dogadjaji
 * eksplicitno nabraja "grant/revoke" kao obavezan) — isti obrazac kao
 * `App\Domain\Consent\PatientExportService::export()`: `flush()` odmah, ne cekati
 * `App\Http\Middleware\AuditRequest` na kraju HTTP zahtjeva, jer ovaj servis mora garantovati
 * upis i kad se pozove van HTTP toka.
 */
final class ConsentGrantService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CurrentUserContext $currentUserContext,
    ) {}

    /**
     * openapi.yaml `#/components/schemas/ConsentGrant.scopes` enum — jedine granularne kategorije
     * koje pacijent smije dijeliti. Nabrojane ovdje (ne kao poseban enum) jer ConsentGrant.scopes
     * ostaje `text[]` kolona (ArrayOfStringsCast, ne PHP enum cast) i van dosega ovog taska je
     * mijenjati taj cast.
     *
     * @var list<string>
     */
    private const array VALID_SCOPES = [
        'allergies',
        'medications',
        'dental_history',
        'documents',
        'treatment_plans',
    ];

    /**
     * @param  list<string>  $sourceOrganizationIds
     * @param  list<string>  $scopes
     */
    public function grant(
        PatientIdentity $patient,
        string $recipientOrganizationId,
        array $sourceOrganizationIds,
        array $scopes,
        string $purpose,
        string $noticeVersion,
        ?CarbonImmutable $validUntil = null,
    ): ConsentGrant {
        if ($scopes === []) {
            throw new InvalidArgumentException('Saglasnost mora navesti bar jedan scope.');
        }

        foreach ($scopes as $scope) {
            if (! in_array($scope, self::VALID_SCOPES, true)) {
                throw new InvalidArgumentException(sprintf('Nepoznat consent scope: "%s".', $scope));
            }
        }

        $grant = ConsentGrant::create([
            'patient_identity_id' => $patient->id,
            'recipient_organization_id' => $recipientOrganizationId,
            'source_organization_ids' => $sourceOrganizationIds,
            'scopes' => $scopes,
            'purpose' => $purpose,
            'status' => ConsentStatus::Active,
            'valid_from' => CarbonImmutable::now(),
            'valid_until' => $validUntil,
            'notice_version' => $noticeVersion,
        ]);

        $this->auditLogger->record(new AuditEvent(
            action: 'consent_grant.grant',
            resourceType: 'consent_grants',
            resourceId: $grant->id,
            patientIdentityId: $patient->id,
            purpose: Purpose::PatientSelfService->value,
            consentGrantId: $grant->id,
            result: 'success',
            context: ['recipient_organization_id' => $recipientOrganizationId, 'scopes' => $scopes],
            actorUserId: $this->currentUserContext->id(),
            actingOrganizationId: null,
        ));
        $this->auditLogger->flush();

        return $grant;
    }

    /**
     * Povlacenje saglasnosti: prekida BUDUCI pristup (status=revoked, revoked_at=now), ali nikad
     * ne dira vec nastalu klinicku dokumentaciju ordinacije (T403 acceptance "povlacenje
     * prekida buduci pristup, ali ne brise vec nastalu dokumentaciju ordinacije") — ovo je
     * prirodna posljedica cinjenice da ovaj metod mijenja ISKLJUCIVO consent_grants red, nikad
     * encounters/clinical_notes/itd. `AccessEvaluator::evaluateCareRelationship()` na sljedecem
     * pozivu vise nece naci status=active red za ovog primaoca pa ce pristup pasti.
     */
    public function revoke(ConsentGrant $grant): ConsentGrant
    {
        $grant->status = ConsentStatus::Revoked;
        $grant->revoked_at = CarbonImmutable::now();
        $grant->save();

        $this->auditLogger->record(new AuditEvent(
            action: 'consent_grant.revoke',
            resourceType: 'consent_grants',
            resourceId: $grant->id,
            patientIdentityId: $grant->patient_identity_id,
            purpose: Purpose::PatientSelfService->value,
            consentGrantId: $grant->id,
            result: 'success',
            context: [],
            actorUserId: $this->currentUserContext->id(),
            actingOrganizationId: null,
        ));
        $this->auditLogger->flush();

        return $grant;
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;

/**
 * docs/security/SECURITY-PRIVACY.md § "Break-glass": "Dozvoljen samo privilegovanim kliničkim
 * ulogama uz razlog, ponovnu autentikaciju, vremensko ograničenje i alarm DPO-u."
 *
 * Ovaj servis pokriva razlog, vremensko ograničenje i alarm-preko-audita (vidi TODO ispod za
 * stvarni notifikacioni kanal). Ponovna autentikacija (re-auth) je odgovornost auth sloja i
 * NIJE implementirana ovdje jer T401 (login/OTP/MFA) još ne postoji — pozivalac (buduci
 * kontroler/endpoint) je odgovoran da re-auth izvrši PRIJE poziva issue(), analogno kako
 * "privilegovana klinička uloga" provjera ide kroz Gate/Policy prije nego što se ova metoda
 * uopšte pozove (tasks.md T004 opseg je middleware/policy/audit, ne auth flow).
 *
 * Bez obzira na ishod (odbijeno ili izdato), poziv se UVIJEK auditira sa purpose='break_glass' —
 * to je jedini način da DPO uopšte sazna da je break-glass pokušan.
 */
final class BreakGlassRequest
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function issue(
        User $user,
        Organization $organization,
        PatientIdentity $patient,
        string $reason,
        int $ttlMinutes = 30,
    ): BreakGlassGrant {
        $reason = trim($reason);

        if ($reason === '') {
            $this->auditLogger->record(new AuditEvent(
                action: 'break_glass.denied',
                resourceType: 'patient_identity',
                resourceId: $patient->id,
                patientIdentityId: $patient->id,
                purpose: Purpose::BreakGlass->value,
                consentGrantId: null,
                result: 'denied',
                context: ['reason_missing' => true],
                actorUserId: $user->id,
                actingOrganizationId: $organization->id,
            ));

            throw new BreakGlassDeniedException('Break-glass zahtjev mora navesti razlog.');
        }

        $issuedAt = Carbon::now();
        $expiresAt = $issuedAt->clone()->addMinutes($ttlMinutes);

        // TODO(T401/notifikacije): stvarni alarm DPO-u (email/webhook) ide kroz notifikacioni
        // sloj koji još ne postoji u repou. Audit red je do tada izvor istine — DPO ga vidi kroz
        // AccessAuditLogPolicy (audit.read), ne kroz push notifikaciju.
        $this->auditLogger->record(new AuditEvent(
            action: 'break_glass.granted',
            resourceType: 'patient_identity',
            resourceId: $patient->id,
            patientIdentityId: $patient->id,
            purpose: Purpose::BreakGlass->value,
            consentGrantId: null,
            result: 'granted',
            context: [
                'reason' => $reason,
                'ttl_minutes' => $ttlMinutes,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            actorUserId: $user->id,
            actingOrganizationId: $organization->id,
        ));

        return new BreakGlassGrant($user->id, $organization->id, $patient->id, $reason, $issuedAt, $expiresAt);
    }
}

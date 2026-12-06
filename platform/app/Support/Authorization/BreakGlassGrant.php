<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use Illuminate\Support\Carbon;

/**
 * Vremenski ograničen override izdat kroz BreakGlassRequest::issue(). docs/security/SECURITY-PRIVACY.md
 * § "Break-glass": "dozvoljen samo privilegovanim kliničkim ulogama uz razlog, ponovnu
 * autentikaciju, vremensko ograničenje i alarm DPO-u."
 */
final readonly class BreakGlassGrant
{
    public function __construct(
        public string $userId,
        public string $organizationId,
        public string $patientIdentityId,
        public string $reason,
        public Carbon $issuedAt,
        public Carbon $expiresAt,
    ) {}

    public function isExpired(?Carbon $now = null): bool
    {
        return ($now ?? Carbon::now())->greaterThanOrEqualTo($this->expiresAt);
    }
}

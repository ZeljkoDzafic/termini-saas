<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi" / Ustav §1. Emitovan iz App\Domain\Emergency\EmergencyRouter za SVAKO
 * hitno rutiranje. Namjerno bez patient_identity_id i bez koordinata (ADR-0009) — isti razlog kao
 * `emergency_routing_logs` (vidi taj model).
 */
final class EmergencyRoutingServed
{
    use Dispatchable;

    public function __construct(
        public readonly bool $redFlag,
        public readonly float $radiusKm,
        public readonly int $resultsCount,
        public readonly ?string $servedLocationId,
    ) {}
}

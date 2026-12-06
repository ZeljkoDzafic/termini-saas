<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi" / ADR-0011. Emitovan za SVAKI potvrdjen termin pogodjen zatvaranjem ili
 * odsustvom, nakon sto je RescheduleWorkflow primjenio eksplicitnu odluku osoblja —
 * $resolution je vrijednost App\Domain\Availability\AppointmentImpactResolution.
 */
final class AppointmentImpactedByClosure
{
    use Dispatchable;

    public function __construct(
        public readonly string $appointmentId,
        public readonly string $resolution,
    ) {}
}

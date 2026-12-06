<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use Carbon\CarbonImmutable;

/**
 * Jedna stavka projektovanog odontograma: stanje jednog zuba (ili jedne povrsine zuba) u
 * jednom trenutku, izvedeno iz "pobjednickog" tooth_events reda (vidi OdontogramProjector).
 *
 * $surface je null za dogadjaje bez povrsine (npr. cijeli zub / status na nivou zuba).
 */
final readonly class ToothStateEntry
{
    public function __construct(
        public FdiToothCode $tooth,
        public ?ToothSurface $surface,
        public ToothEventType $eventType,
        public ToothEventStatus $status,
        public ?string $clinicalCode,
        public CarbonImmutable $effectiveAt,
        public string $organizationId,
        public string $sourceToothEventId,
    ) {}
}

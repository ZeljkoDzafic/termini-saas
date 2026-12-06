<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\Slot;
use App\Models\Location;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * T302: tanak javni ulaz u AvailabilityEngine za normalan (ne-hitni) booking tok — koraci 1-6
 * booking algoritma. Ustav §1/EMERGENCY-CARE.md "Rezervisani hitni slotovi": normalan SlotFinder
 * NIKAD ne vidi slotove rezervisane za hitni kanal (`includeEmergencyReserved: false`); to je
 * iskljucivo posao App\Domain\Emergency\EmergencyReserveService.
 */
final class SlotFinder
{
    public function __construct(private readonly AvailabilityEngine $engine) {}

    /**
     * @return list<Slot>
     */
    public function find(
        Service $service,
        Location $location,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        ?Provider $onlyProvider = null,
    ): array {
        return $this->engine->findSlots(
            service: $service,
            location: $location,
            rangeStart: $rangeStart,
            rangeEnd: $rangeEnd,
            includeEmergencyReserved: false,
            onlyProvider: $onlyProvider,
        );
    }
}

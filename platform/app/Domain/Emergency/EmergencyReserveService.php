<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

use App\Domain\Availability\AvailabilityEngine;
use App\Domain\Availability\Slot;
use App\Models\Location;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * T904: `services.emergency_reserve_slots_per_day` slotovi su vidljivi i rezervabilni SAMO kroz
 * hitni kanal (hitna stranica ili trijaza sa crvenom zastavicom) — normalan
 * App\Domain\Scheduling\SlotFinder ih nikad ne vidi jer poziva AvailabilityEngine sa
 * `includeEmergencyReserved: false`. Ovaj servis je JEDINO mjesto koje poziva engine sa `true`.
 */
final class EmergencyReserveService
{
    public function __construct(private readonly AvailabilityEngine $engine) {}

    /**
     * Svi slotovi vidljivi hitnom kanalu (redovni + rezervisana kvota).
     *
     * @return list<Slot>
     */
    public function findEmergencySlots(Service $service, Location $location, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        return $this->engine->findSlots(
            service: $service,
            location: $location,
            rangeStart: $rangeStart,
            rangeEnd: $rangeEnd,
            includeEmergencyReserved: true,
        );
    }

    /**
     * Samo rezervisani dio kvote (dijagnostika/testovi) — razlika izmedju ovoga i onoga sto
     * normalan SlotFinder vidi je tacno hitna rezerva.
     *
     * @return list<Slot>
     */
    public function reservedOnly(Service $service, Location $location, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        return array_values(array_filter(
            $this->findEmergencySlots($service, $location, $rangeStart, $rangeEnd),
            static fn (Slot $slot): bool => $slot->emergencyReserved,
        ));
    }
}

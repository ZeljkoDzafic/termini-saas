<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use Carbon\CarbonImmutable;

/**
 * Jedan kandidat-termin koji je AvailabilityEngine izracunao: konkretan provider, lokacija i
 * usluga u konkretnom vremenskom prozoru. Ne nosi rezervaciju resursa — ta odluka (koja tacno
 * stolica/oprema) pada na BookingService::confirm() koji ponovo provjerava unutar transakcije
 * (korak 7 booking algoritma), jer izmedju prikaza slota i potvrde moze proci vrijeme.
 */
final readonly class Slot
{
    public function __construct(
        public string $providerId,
        public string $locationId,
        public string $serviceId,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        /**
         * Ustav §1 / EMERGENCY-CARE.md "Rezervisani hitni slotovi": true ako ovaj slot spada u
         * services.emergency_reserve_slots_per_day kvotu, vidljivu iskljucivo hitnom kanalu.
         */
        public bool $emergencyReserved = false,
    ) {}
}

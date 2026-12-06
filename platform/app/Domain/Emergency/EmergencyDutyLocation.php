<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

use Carbon\CarbonImmutable;

/**
 * Jedna dezurna ordinacija u odgovoru EmergencyRouter-a. Namjerno bez ikakvog kliničkog ili
 * pacijentovog podatka — samo ono sto EMERGENCY-CARE.md "Javna stranica" trazi za prikaz.
 */
final readonly class EmergencyDutyLocation
{
    public function __construct(
        public string $locationId,
        public string $name,
        public ?string $phone,
        public ?float $distanceKm,
        public CarbonImmutable $dutyUntil,
        public bool $walkInOnly,
    ) {}
}

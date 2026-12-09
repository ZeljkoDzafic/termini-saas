<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use Carbon\CarbonImmutable;

/**
 * Dogadjaj koji saljemo u vanjski kalendar pruzaoca. MINIMIZACIJA (kalendar zivi kod treceg lica):
 * naslov je opsti ("Termin"), opis i lokacija bez imena klijenta, telefona i bilo kojeg identifikatora.
 */
final readonly class ExternalEvent
{
    public function __construct(
        public string $appointmentId,
        public string $title,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public ?string $location = null,
    ) {}
}

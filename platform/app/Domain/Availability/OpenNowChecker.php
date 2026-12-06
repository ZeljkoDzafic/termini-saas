<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Location;
use Carbon\CarbonImmutable;

/**
 * Kanonski "otvoreno sada" izracun (ZADATAK 5): radno vrijeme lokacije (koje vec iskljucuje
 * `public_holidays` preko PublicHolidayResolver) minus objavljena zatvaranja koja blokiraju
 * booking (`location_closures`). Ovo je jedina razlika u odnosu na privremeni
 * LocationOpeningHoursOpenNowResolver — taj namjerno ne zna za praznike.
 *
 * Ne ukljucuje `provider_absences` ni `engagement_schedules` — "otvoreno sada" je pitanje o
 * LOKACIJI (da li su vrata ordinacije otvorena), ne o pojedinacnom stomatologu; to razlikovanje
 * odrzava isti opseg kao privremena implementacija i OpenNowResolver interfejs (prima samo
 * Location, ne Provider).
 */
final class OpenNowChecker
{
    public function __construct(
        private readonly OpeningHoursResolver $openingHours = new OpeningHoursResolver,
        private readonly ClosureService $closures = new ClosureService,
    ) {}

    public function isOpenNow(Location $location, CarbonImmutable $atUtc): bool
    {
        // Malen prozor oko trenutka provjere — dovoljan da OpeningHoursResolver/ClosureService
        // (koji rade nad [start, end) rasponima) izracunaju pozitivan/negativan interval, bez
        // potrebe da se uvodi poseban "trenutni presjek" upit.
        $windowStart = $atUtc;
        $windowEnd = $atUtc->addSecond();

        $positive = $this->openingHours->resolve($location, $windowStart, $windowEnd);

        if ($positive->isEmpty()) {
            return false;
        }

        $negative = $this->closures->blockingIntervalSet($location, $windowStart, $windowEnd);

        return $positive->subtract($negative)->containsInstant($atUtc);
    }
}

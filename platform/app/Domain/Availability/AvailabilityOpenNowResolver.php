<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Models\Location;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * ZADATAK 5: kanonska implementacija OpenNowResolver, koja zamjenjuje privremeni
 * App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver kao PODRAZUMIJEVANU
 * implementaciju (vidjeti binding u AppServiceProvider::register()). Razlika prema privremenoj
 * implementaciji: ova ukljucuje `public_holidays` (preko PublicHolidayResolver, u sklopu
 * OpeningHoursResolver-a) — puni dan koji pada na drzavni praznik nikad nije "otvoreno", cak i
 * ako `location_opening_hours` za taj dan sedmice inace postoji.
 */
final readonly class AvailabilityOpenNowResolver implements OpenNowResolver
{
    public function __construct(private OpenNowChecker $checker = new OpenNowChecker) {}

    public function isOpenNow(Location $location, ?CarbonImmutable $atUtc = null): bool
    {
        return $this->checker->isOpenNow($location, $atUtc ?? CarbonImmutable::now(new DateTimeZone('UTC')));
    }
}

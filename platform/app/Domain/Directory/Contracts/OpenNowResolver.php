<?php

declare(strict_types=1);

namespace App\Domain\Directory\Contracts;

use App\Models\Location;
use Carbon\CarbonImmutable;

/**
 * "Otvoreno sada" (DIRECTORY-GEO.md, `spec.md` US-10) mora se racunati u timezone-u LOKACIJE,
 * nikad servera ni klijenta. Ovaj interfejs postoji da Direktorijum (T803/T804) ne zavisi
 * direktno od implementacije Availability domena (app/Domain/Availability), koji paralelno
 * gradi drugi agent i koji ce vjerovatno postati kanonski izvor za dostupnost (radno vrijeme +
 * zatvaranja + praznici + odsustva).
 *
 * NAPOMENA ZA SPAJANJE: kad app/Domain/Availability/OpenNowChecker (ili AvailabilityEngine)
 * bude gotov, on treba implementirati OVAJ interfejs (ili se Directory treba prebaciti da
 * koristi njegov ekvivalent) umjesto privremene implementacije
 * App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver, koja cita samo
 * `location_opening_hours` + `location_closures` i namjerno NE zna za `public_holidays` ni za
 * `provider_absences` (to je posao punog availability engine-a).
 */
interface OpenNowResolver
{
    /**
     * @param  CarbonImmutable|null  $atUtc  Trenutak provjere u UTC-u; null = stvarno "sada".
     *                                       Parametar postoji da testovi mogu zamrznuti vrijeme
     *                                       bez oslanjanja na Carbon::setTestNow() unutar servisa.
     */
    public function isOpenNow(Location $location, ?CarbonImmutable $atUtc = null): bool;
}

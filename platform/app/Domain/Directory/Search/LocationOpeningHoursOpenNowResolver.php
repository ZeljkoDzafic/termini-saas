<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationOpeningHour;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * PRIVREMENA implementacija OpenNowResolver dok app/Domain/Availability (drugi agent, paralelno)
 * ne isporuci kanonski AvailabilityEngine/OpenNowChecker — vidi napomenu za spajanje u
 * App\Domain\Directory\Contracts\OpenNowResolver.
 *
 * Cita SAMO `location_opening_hours` i aktivna `location_closures` direktno; NAMJERNO ne zna za
 * `public_holidays` niti `provider_absences` (to ostaje posao punog availability engine-a).
 *
 * DIRECTORY-GEO.md "Otvoreno sada": izracun MORA biti u timezone-u LOKACIJE, nikad servera ni
 * klijenta. Zato se "sada" eksplicitno racuna u UTC-u (CarbonImmutable::now(new
 * DateTimeZone('UTC'))), NE preko now()/config('app.timezone') koji bi tiho pokupio serverski
 * podrazumijevani timezone, i tek onda konvertuje u locations.timezone.
 */
final readonly class LocationOpeningHoursOpenNowResolver implements OpenNowResolver
{
    public function isOpenNow(Location $location, ?CarbonImmutable $atUtc = null): bool
    {
        // Geokodiranost lokacije se NE provjerava ovdje — to je odgovornost
        // PracticeSearchService (lokacija bez geokodirane adrese se uopste ne vraca u geo
        // pretrazi), dok "otvoreno sada" ostaje smisleno pitanje i za direktan URL profila
        // lokacije koja jos nema geokodiranu adresu.
        $nowUtc = $atUtc ?? CarbonImmutable::now(new DateTimeZone('UTC'));
        $localNow = $nowUtc->setTimezone(new DateTimeZone($location->timezone));

        if ($this->hasBlockingClosureAt($location, $nowUtc)) {
            return false;
        }

        return $this->hasOpenIntervalAt($location, $localNow);
    }

    private function hasBlockingClosureAt(Location $location, CarbonImmutable $nowUtc): bool
    {
        // withoutTenantScope(): javni direktorijum je namjerno cross-tenant (kao Platform panel
        // po komentaru u BelongsToTenant) — anonimni posjetilac pretrazuje lokacije SVIH
        // ordinacija, bez ikad postavljenog TenantContext-a, pa BelongsToTenant scope ovdje ne
        // moze niti smije vaziti.
        /** @var iterable<LocationClosure> $closures */
        $closures = LocationClosure::withoutTenantScope()
            ->where('location_id', $location->id)
            ->where('published', true)
            ->where('blocks_booking', true)
            ->get();

        foreach ($closures as $closure) {
            $period = $closure->period;
            $start = $period->start;
            $end = $period->end;

            $afterStart = $start === null || $nowUtc->greaterThanOrEqualTo($start);
            $beforeEnd = $end === null || $nowUtc->lessThan($end);

            if ($afterStart && $beforeEnd) {
                return true;
            }
        }

        return false;
    }

    private function hasOpenIntervalAt(Location $location, CarbonImmutable $localNow): bool
    {
        // Konvencija weekday (0..6): 0 = nedjelja ... 6 = subota — isto sto Carbon::dayOfWeek i
        // PostgreSQL EXTRACT(DOW) vracaju (schema.sql sekcija 03 CHECK weekday BETWEEN 0 AND 6).
        $weekday = $localNow->dayOfWeek;
        $today = $localNow->toDateString();
        $timeOfDay = $localNow->format('H:i:s');

        /** @var iterable<LocationOpeningHour> $hours */
        $hours = LocationOpeningHour::withoutTenantScope()
            ->where('location_id', $location->id)
            ->where('weekday', $weekday)
            ->get();

        foreach ($hours as $hour) {
            if ($hour->opens_at === null || $hour->closes_at === null) {
                continue;
            }

            $range = $hour->effective_range;
            $startsOk = $range->start === null || $today >= $range->start->toDateString();
            $endsOk = $range->end === null || $today < $range->end->toDateString();

            if (! $startsOk || ! $endsOk) {
                continue;
            }

            if ($timeOfDay >= $hour->opens_at && $timeOfDay < $hour->closes_at) {
                return true;
            }
        }

        return false;
    }
}

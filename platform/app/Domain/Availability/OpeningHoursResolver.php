<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Support\Database\Values\DateRange;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * Gradi pozitivan IntervalSet radnog vremena lokacije za dati datumski raspon, minus praznici.
 * ARCHITECTURE.md "Dostupnost kao presjek intervala" i ADR-0011: timezone je vezan za lokaciju
 * (`locations.timezone`), NIKAD za server ili klijenta — sav rad sa satima/danima ovdje ide kroz
 * $location->timezone, nikad kroz CarbonImmutable::now() ili serversku podrazumijevanu zonu.
 *
 * Konvencija dana sedmice: 0 = nedjelja ... 6 = subota (isto kao PostgreSQL EXTRACT(DOW) i
 * Carbon::SUNDAY/dayOfWeek), jer ni schema.sql ni openapi.yaml eksplicitno ne biraju konvenciju
 * osim raspona 0-6 — ovo je eksplicitna odluka ovog resolvera, dokumentovana ovdje.
 */
final class OpeningHoursResolver
{
    public function __construct(private readonly PublicHolidayResolver $holidays = new PublicHolidayResolver) {}

    /**
     * @return IntervalSet pozitivan interval otvorenosti lokacije u [$rangeStart, $rangeEnd),
     *                     minus puni dani koji padaju na državni praznik iz public_holidays.
     */
    public function resolve(Location $location, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): IntervalSet
    {
        $timezone = $location->timezone;

        // BUG NADJEN U PREKINUTOM RADU (fix): $location->openingHours()->get() ide kroz
        // BelongsToTenant global scope, sto baca MissingTenantContextException u svakom
        // neautentikovanom/cross-tenant pozivu (npr. javno "otvoreno sada" iz ZADATKA 5). Radno
        // vrijeme lokacije je namjerno javan podatak (AVAILABILITY-CLOSURES.md "Pregled entiteta":
        // location_opening_hours je javno vidljivo kao radno vrijeme na profilu), pa citanje po
        // eksplicitnom location_id preko withoutTenantScope() ne otkriva nista sto tenant izolacija
        // treba da sakrije — isti obrazac kao LocationOpeningHoursOpenNowResolver (privremena
        // implementacija koju ovaj resolver zamjenjuje).
        $openingHours = LocationOpeningHour::withoutTenantScope()
            ->where('location_id', $location->id)
            ->get();

        if ($openingHours->isEmpty()) {
            // AVAILABILITY-CLOSURES.md "Edge case-ovi": lokacija bez definisanog radnog vremena
            // ne ulazi u booking (nema osnove za presjek u koraku 4 booking algoritma).
            return IntervalSet::empty();
        }

        $ranges = [];

        $cursor = $rangeStart->setTimezone($timezone)->startOfDay();
        $localEnd = $rangeEnd->setTimezone($timezone);

        while ($cursor->lessThan($localEnd)) {
            $weekday = $cursor->dayOfWeek;
            $date = $cursor->toDateString();

            foreach ($openingHours as $entry) {
                if ($entry->weekday !== $weekday) {
                    continue;
                }

                if (! $this->dateWithinEffectiveRange($entry->effective_range, $cursor)) {
                    continue;
                }

                if ($entry->opens_at === null || $entry->closes_at === null) {
                    continue;
                }

                $opens = CarbonImmutable::createFromFormat(
                    'Y-m-d H:i:s',
                    $date.' '.$this->normalizeTime($entry->opens_at),
                    $timezone,
                );
                $closes = CarbonImmutable::createFromFormat(
                    'Y-m-d H:i:s',
                    $date.' '.$this->normalizeTime($entry->closes_at),
                    $timezone,
                );

                // Carbon::createFromFormat() vraca ?static (null na neuspjeh), NE `false` kao
                // native DateTime::createFromFormat().
                if ($opens === null || $closes === null || ! $opens->lessThan($closes)) {
                    // opens_at < closes_at je DB CHECK constraint pa se ovo ne ocekuje u praksi;
                    // odbrambeno preskacemo umjesto da srusimo cijeli upit zbog jednog reda.
                    continue;
                }

                $ranges[] = new TimeRange($opens, $closes);
            }

            $cursor = $cursor->addDay();
        }

        $positive = IntervalSet::of(...$ranges);
        $positive = $positive->intersect(IntervalSet::of(new TimeRange($rangeStart, $rangeEnd)));

        // T1007: praznici su izdvojeni u PublicHolidayResolver da ih OpenNowChecker/ClosureService
        // mogu koristiti bez duplirane logike (vidi taj fajl za ogranicenje o entitetima BiH).
        $holidays = $this->holidays->intervalSet($location, $rangeStart, $rangeEnd);

        return $positive->subtract($holidays);
    }

    private function dateWithinEffectiveRange(?DateRange $range, CarbonImmutable $date): bool
    {
        if ($range === null) {
            return true;
        }

        $start = $range->start;
        $end = $range->end;

        if ($start !== null && $date->lessThan($start)) {
            return false;
        }

        if ($end !== null && ! $date->lessThan($end)) {
            return false;
        }

        return true;
    }

    /**
     * `time` kolone dolaze iz PDO pgsql kao string "HH:MM:SS" (ili sa mikrosekundama) — ovo
     * osigurava oblik koji createFromFormat('Y-m-d H:i:s', ...) ocekuje.
     */
    private function normalizeTime(string $time): string
    {
        $parts = explode('.', $time, 2);

        return $parts[0];
    }
}

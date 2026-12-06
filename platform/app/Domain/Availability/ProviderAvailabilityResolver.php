<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\EngagementSchedule;
use App\Models\Location;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Support\Database\Values\DateRange;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * Dostupnost stomatologa: pozitivan interval iz `engagement_schedules` (ogranicen periodom
 * angazmana), minus odsustva (preko CrossPracticeBusyMask, koja vec primjenjuje vidljivost) i
 * minus postojece zauzece (`provider_busy_intervals`). AVAILABILITY-CLOSURES.md "Raspored
 * angazmana stomatologa": raspored ne moze preci period angazmana, i prestaje generisati slotove
 * nakon isteka (`ends_on`).
 */
final class ProviderAvailabilityResolver
{
    public function __construct(private readonly CrossPracticeBusyMask $busyMask) {}

    /**
     * Pozitivan interval iz engagement_schedules za dati angazman na datoj lokaciji, unutar
     * $rangeStart/$rangeEnd, i vec ogranicen na starts_on/ends_on angazmana — bez toga bi
     * istekao angazman i dalje "curio" slotove nakon zvanicnog kraja.
     */
    public function scheduleIntervalSet(
        ProviderEngagement $engagement,
        Location $location,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): IntervalSet {
        $timezone = $location->timezone;

        $engagementWindow = $this->engagementWindow($engagement, $timezone);
        $clippedStart = $rangeStart->greaterThan($engagementWindow['start']) ? $rangeStart : $engagementWindow['start'];
        $clippedEnd = $engagementWindow['end'] !== null && $engagementWindow['end']->lessThan($rangeEnd)
            ? $engagementWindow['end']
            : $rangeEnd;

        if (! $clippedStart->lessThan($clippedEnd)) {
            return IntervalSet::empty();
        }

        /** @var iterable<EngagementSchedule> $schedules */
        $schedules = EngagementSchedule::query()
            ->where('engagement_id', $engagement->id)
            ->where('location_id', $location->id)
            ->get();

        $ranges = [];
        $cursor = $clippedStart->setTimezone($timezone)->startOfDay();
        $localEnd = $clippedEnd->setTimezone($timezone);

        while ($cursor->lessThan($localEnd)) {
            $weekday = $cursor->dayOfWeek;
            $date = $cursor->toDateString();

            foreach ($schedules as $schedule) {
                if ($schedule->weekday !== $weekday) {
                    continue;
                }

                if (! $this->dateWithinRange($schedule->effective_range, $cursor)) {
                    continue;
                }

                $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' '.$this->normalizeTime((string) $schedule->starts_at), $timezone);
                $end = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' '.$this->normalizeTime((string) $schedule->ends_at), $timezone);

                // Carbon::createFromFormat() vraca ?static (null na neuspjeh), NE `false` kao
                // native DateTime::createFromFormat() — provjera je ispravljena da zaista hvata
                // neuspjeh parsiranja umjesto da bude mrtav kod (PHPStan: "always false").
                if ($start === null || $end === null || ! $start->lessThan($end)) {
                    continue;
                }

                $ranges[] = new TimeRange($start, $end);
            }

            $cursor = $cursor->addDay();
        }

        return IntervalSet::of(...$ranges)->intersect(IntervalSet::of(new TimeRange($clippedStart, $clippedEnd)));
    }

    /**
     * Zauzece providera od vec postojecih termina (provider_busy_intervals, active=true) —
     * ovo pokriva i buffer prije/poslije jer BookingService upisuje busy interval koji vec
     * ukljucuje buffer (vidi AvailabilityEngine).
     */
    public function busyIntervalSet(Provider $provider, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): IntervalSet
    {
        $window = new TimeRange($rangeStart, $rangeEnd);

        $intervals = ProviderBusyInterval::query()
            ->where('provider_id', $provider->id)
            ->where('active', true)
            ->get();

        $ranges = [];

        foreach ($intervals as $interval) {
            if (! IntervalSet::of($interval->slot)->intersect(IntervalSet::of($window))->isEmpty()) {
                $ranges[] = $interval->slot;
            }
        }

        return IntervalSet::of(...$ranges);
    }

    /**
     * Konacna dostupnost providera za jedan angazman: raspored minus odsustvo (iz ugla
     * $viewingOrganizationId — obicno angazmanova organizacija) minus postojece zauzece.
     */
    public function resolve(
        ProviderEngagement $engagement,
        Location $location,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
    ): IntervalSet {
        // loadMissing, NE lijeno `$engagement->provider`: lokalno je Model::shouldBeStrict()
        // ukljucen i lijeno ucitavanje baca LazyLoadingViolationException — sto je rusilo izbor
        // slobodnih termina u Practice panelu i DemoScheduleSeeder (spec 002). Testovi to nisu
        // vidjeli jer strogi mod vazi samo za APP_ENV=local.
        $engagement->loadMissing('provider');

        /** @var Provider $provider */
        $provider = $engagement->provider;

        $schedule = $this->scheduleIntervalSet($engagement, $location, $rangeStart, $rangeEnd);
        $absences = $this->busyMask->busyIntervalSet($provider, $engagement->organization_id, $rangeStart, $rangeEnd);
        $busy = $this->busyIntervalSet($provider, $rangeStart, $rangeEnd);

        return $schedule->subtract($absences)->subtract($busy);
    }

    /**
     * Da li je pruzalac slobodan tokom CIJELOG [$start, $end) — koristi ga BookingService::confirm()
     * u koraku 7 (ponovna provjera unutar transakcije, Ustav §5) bez potrebe da poziva resolve() i
     * sam racuna pokrivenost.
     */
    public function isAvailable(ProviderEngagement $engagement, Location $location, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $this->resolve($engagement, $location, $start, $end)->covers(new TimeRange($start, $end));
    }

    /**
     * @return array{start: CarbonImmutable, end: ?CarbonImmutable}
     */
    private function engagementWindow(ProviderEngagement $engagement, string $timezone): array
    {
        // Carbon::createFromFormat() vraca ?static (null na neuspjeh), NE `false` kao native
        // DateTime::createFromFormat() — dolje su i provjera i redoslijed ispravljeni: prije je
        // ->addDay() pozivan direktno na (potencijalno null) rezultat createFromFormat() prije
        // provjere, sto bi puklo da je parsiranje ikad stvarno omanulo.
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $engagement->starts_on->toDateString().' 00:00:00', $timezone);
        $endBase = $engagement->ends_on !== null
            ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $engagement->ends_on->toDateString().' 00:00:00', $timezone)
            : null;
        $end = $endBase?->addDay();

        return [
            'start' => $start === null ? CarbonImmutable::now($timezone) : $start,
            'end' => $end,
        ];
    }

    private function dateWithinRange(?DateRange $range, CarbonImmutable $date): bool
    {
        if ($range === null) {
            return true;
        }

        if ($range->start !== null && $date->lessThan($range->start)) {
            return false;
        }

        if ($range->end !== null && ! $date->lessThan($range->end)) {
            return false;
        }

        return true;
    }

    private function normalizeTime(string $time): string
    {
        return explode('.', $time, 2)[0];
    }
}

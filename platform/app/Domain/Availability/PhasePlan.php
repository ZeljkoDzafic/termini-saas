<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Service;
use App\Models\ServicePhase;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Plan faza usluge (ADR T-0001 korak 3, `passive_phases`). Faza je aktivna (osoblje radi) ili pasivna (osoblje je slobodno,
 * a mjesto/resurs ostaje zauzet). Osoblje je zauzeto samo u aktivnim fazama (po jedan `provider_busy_interval` po
 * uzastopnom nizu aktivnih faza), resursi i radno vrijeme lokacije pokrivaju cijelo trajanje. Buffer prije se pripaja
 * prvom, a buffer poslije zadnjem segmentu osoblja (isto kao kod usluge bez faza, gdje obuhvata cijeli blok).
 *
 * Pocetak termina je valjan ako (a) cijeli prozor (sa baferima) staje u presjek radnog vremena lokacije i dostupnosti
 * resursa, i (b) svaki aktivni segment staje u slobodno vrijeme osoblja. Skup valjanih pocetaka se dobija "erozijom"
 * skupova intervala, bez petlje po svakom minutu. Slotovi se nude na mrezi od `STEP_MINUTES` unutar skupa pocetaka.
 */
final class PhasePlan
{
    public const int STEP_MINUTES = 15;

    /**
     * @param  list<array{active: bool, minutes: int}>  $phases
     */
    private function __construct(private readonly array $phases) {}

    /**
     * Plan usluge ili null kad usluga nema faza (tada vazi obican jedan interval). Zahtijeva tenant kontekst.
     */
    public static function forService(Service $service): ?self
    {
        $rows = $service->phases()->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $phases = $rows->map(static fn (ServicePhase $p): array => ['active' => $p->kind === ServicePhase::ACTIVE, 'minutes' => $p->duration_min])->values()->all();

        return self::fromPhases(array_values($phases));
    }

    /**
     * Ukupno trajanje usluge sa fazama je zbir faza: `services.duration_min` se uskladjuje (javni prikaz, limiti, engine).
     */
    public static function syncServiceDuration(Service $service): void
    {
        $total = (int) $service->phases()->sum('duration_min');

        if ($total > 0 && $service->duration_min !== $total) {
            $service->duration_min = $total;
            $service->save();
        }
    }

    /**
     * @param  list<array{active: bool, minutes: int}>  $phases
     */
    public static function fromPhases(array $phases): self
    {
        if ($phases === [] || ! $phases[0]['active'] || ! $phases[array_key_last($phases)]['active']) {
            throw new InvalidArgumentException('Prva i zadnja faza moraju biti aktivne.');
        }

        foreach ($phases as $phase) {
            if ($phase['minutes'] <= 0) {
                throw new InvalidArgumentException('Faza mora trajati bar jedan minut.');
            }
        }

        return new self($phases);
    }

    public function totalMinutes(): int
    {
        return array_sum(array_column($this->phases, 'minutes'));
    }

    /**
     * Uzastopne aktivne faze spojene u segmente: [pomak od pocetka u minutama, trajanje].
     *
     * @return list<array{0: int, 1: int}>
     */
    public function activeSegments(): array
    {
        $segments = [];
        $offset = 0;

        foreach ($this->phases as $phase) {
            if ($phase['active']) {
                $last = array_key_last($segments);

                if ($last !== null && $segments[$last][0] + $segments[$last][1] === $offset) {
                    $segments[$last][1] += $phase['minutes'];
                } else {
                    $segments[] = [$offset, $phase['minutes']];
                }
            }

            $offset += $phase['minutes'];
        }

        return $segments;
    }

    /**
     * Intervali u kojima je osoblje zauzeto za termin koji pocinje u $start (sa baferima na prvom/zadnjem segmentu).
     *
     * @return list<TimeRange>
     */
    public function providerWindows(CarbonImmutable $start, int $bufferBeforeMin, int $bufferAfterMin): array
    {
        $segments = $this->activeSegments();
        $lastIndex = array_key_last($segments);
        $windows = [];

        foreach ($segments as $index => [$offset, $length]) {
            $from = $start->addMinutes($offset - ($index === 0 ? $bufferBeforeMin : 0));
            $to = $start->addMinutes($offset + $length + ($index === $lastIndex ? $bufferAfterMin : 0));
            $windows[] = new TimeRange($from, $to);
        }

        return $windows;
    }

    /**
     * Intervali zauzeca osoblja za bilo koju uslugu: sa fazama po segmentima, bez faza jedan blok sa baferima.
     *
     * @return list<TimeRange>
     */
    public static function providerWindowsFor(Service $service, CarbonImmutable $start, CarbonImmutable $end, int $bufferBeforeMin, int $bufferAfterMin): array
    {
        $plan = self::forService($service);

        return $plan instanceof self
            ? $plan->providerWindows($start, $bufferBeforeMin, $bufferAfterMin)
            : [new TimeRange($start->subMinutes($bufferBeforeMin), $end->addMinutes($bufferAfterMin))];
    }

    /**
     * Slotovi za jedno osoblje: $providerFree je njegova slobodna dostupnost, $locationAndResources presjek radnog vremena
     * lokacije i dostupnosti resursa (oba vec bez zatvaranja/zauzeca).
     *
     * @return list<TimeRange>
     */
    public function slots(IntervalSet $providerFree, IntervalSet $locationAndResources, int $bufferBeforeMin, int $bufferAfterMin): array
    {
        $total = $this->totalMinutes();
        $starts = self::erode($locationAndResources, -$bufferBeforeMin, $total + $bufferBeforeMin + $bufferAfterMin);

        foreach ($this->activeSegments() as $index => [$offset, $length]) {
            $first = $index === 0;
            $last = $index === array_key_last($this->activeSegments());
            $from = $offset - ($first ? $bufferBeforeMin : 0);
            $len = $length + ($first ? $bufferBeforeMin : 0) + ($last ? $bufferAfterMin : 0);
            $starts = $starts->intersect(self::erode($providerFree, $from, $len));
        }

        $slots = [];

        foreach ($starts->ranges() as $range) {
            if ($range->start === null || $range->end === null) {
                continue;
            }

            for ($cursor = $range->start; $cursor->lessThan($range->end); $cursor = $cursor->addMinutes(self::STEP_MINUTES)) {
                $slots[] = new TimeRange($cursor, $cursor->addMinutes($total), true, false);
            }
        }

        return $slots;
    }

    /**
     * Skup pocetaka s za koje [s + offset, s + offset + length) staje u $set.
     */
    private static function erode(IntervalSet $set, int $offset, int $length): IntervalSet
    {
        $out = [];

        foreach ($set->ranges() as $range) {
            if ($range->start === null || $range->end === null) {
                continue;
            }

            $from = $range->start->subMinutes($offset);
            $lastStart = $range->end->subMinutes($offset + $length);

            if ($lastStart->lessThan($from)) {
                continue;
            }

            $out[] = new TimeRange($from, $lastStart->addMinute(), true, false);
        }

        return IntervalSet::of(...$out);
    }
}

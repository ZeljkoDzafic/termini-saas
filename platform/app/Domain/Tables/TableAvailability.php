<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Enums\AppointmentStatus;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\TableAdjacency;
use App\Models\TableShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dostupnost stolova (spec 006): za datum i broj gostiju vraca slobodne termine sa dodijeljenim stolom ili kombinacijom susjednih stolova.
 *
 * Ne dupliramo engine: zauzece stola je red u `appointment_resources` (isti `EXCLUDE USING gist` kao za stolice i sobe), a blokade
 * stola su `resource_blocks`. Ovaj servis samo racuna ponudu; stvarnu garanciju daje upis u TableReservationService (ponovna
 * provjera u transakciji + EXCLUDE). Mora se zvati u tenant kontekstu (RLS na stolovima i terminima).
 *
 * Konflikt dva boravka: prozori `[pocetak, kraj + buffer)` se preklapaju. Smjena smije preci ponoc (`TableShift::window`), pa zadnje sjedanje i kraj mogu pasti sljedeci kalendarski dan.
 */
final class TableAvailability
{
    /** Statusi termina koji drze sto ili mjesta (zahtjev i drzanje depozita se broje kao zauzeto). */
    private const array ACTIVE = [
        AppointmentStatus::Requested->value,
        AppointmentStatus::Held->value,
        AppointmentStatus::Confirmed->value,
        AppointmentStatus::CheckedIn->value,
        AppointmentStatus::InProgress->value,
    ];

    /**
     * @return list<TableSlot>
     */
    public function slots(
        Location $location,
        string $date,
        int $party,
        ?string $areaId = null,
        bool $public = true,
        ?string $excludeAppointmentId = null,
        ?CarbonImmutable $now = null,
    ): array {
        $ctx = $this->context($location, $date, $excludeAppointmentId);

        if ($ctx === null || $party < 1 || ($public && ($party > $ctx->settings->max_party_size || ! $location->table_booking_enabled))) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $dwell = TableConfig::dwellMinutes($location, $ctx->settings, $party);
        $slots = [];

        foreach ($ctx->shifts as $shift) {
            foreach ($this->starts($ctx, $shift, $ctx->settings->slot_interval_min) as $start) {
                if ($public && ($start->lessThan($now->addMinutes($ctx->settings->min_notice_minutes)) || $start->greaterThan($now->setTimezone($ctx->timezone)->addDays($ctx->settings->max_advance_days)->endOfDay()))) {
                    continue;
                }

                $slot = $this->evaluate($ctx, $start, $dwell, $party, $areaId, $shift, $public);

                if ($slot instanceof TableSlot) {
                    $slots[] = $slot;
                }
            }
        }

        return $slots;
    }

    /**
     * Dodjela za TACAN pocetak. Javni kanal trazi pocetak sa mreze smjene i postuje najavu/horizont/kapacitet smjene; osoblje (public=false) smije
     * i izvan mreze (walk-in, rucni unos), ali samo u radnom danu sa smjenom ili kao walk-in van smjena kad `anyTime` (D7).
     */
    public function slotAt(
        Location $location,
        CarbonImmutable $start,
        int $party,
        ?string $areaId = null,
        bool $public = true,
        ?string $excludeAppointmentId = null,
        bool $anyTime = false,
    ): ?TableSlot {
        $date = $start->setTimezone($location->timezone)->toDateString();

        if ($public) {
            // Pocetak poslije ponoci moze pripadati smjeni koja je poceli prethodnog kalendarskog dana.
            foreach ([$date, CarbonImmutable::parse($date, $location->timezone)->subDay()->toDateString()] as $day) {
                foreach ($this->slots($location, $day, $party, $areaId, true, $excludeAppointmentId) as $slot) {
                    if ($slot->start->equalTo($start)) {
                        return $slot;
                    }
                }
            }

            return null;
        }

        $ctx = $this->context($location, $date, $excludeAppointmentId);

        if ($ctx === null || $party < 1) {
            return null;
        }

        $shift = $ctx->shifts->first(fn (TableShift $s): bool => $this->within($s, $ctx->day, $start)) ?? $this->previousDayShift($location, $ctx->day, $start);

        if (! $shift instanceof TableShift && ! $anyTime) {
            return null;
        }

        $dwell = TableConfig::dwellMinutes($location, $ctx->settings, $party);

        return $this->evaluate($ctx, $start, $dwell, $party, $areaId, $shift instanceof TableShift ? $shift : null, false);
    }

    /**
     * Ukupan broj mjesta (zbir kapaciteta aktivnih stolova) lokacije.
     */
    public function seatCapacity(Location $location): int
    {
        return (int) DiningTable::query()->where('location_id', $location->id)->where('active', true)->sum('capacity_max');
    }

    private function within(TableShift $shift, CarbonImmutable $day, CarbonImmutable $start): bool
    {
        [$from, , $to] = $shift->window($day);

        return $start->greaterThanOrEqualTo($from) && $start->lessThanOrEqualTo($to);
    }

    /** Smjena prethodnog dana koja prelazi ponoc i jos traje u trenutku `$start` (npr. rezervacija u 00:30 pripada veceri od jucer). */
    private function previousDayShift(Location $location, CarbonImmutable $day, CarbonImmutable $start): ?TableShift
    {
        $previous = $day->subDay();

        foreach (TableShift::query()->where('location_id', $location->id)->where('weekday', $previous->dayOfWeekIso)->where('active', true)->get() as $shift) {
            if ($shift->crossesMidnight() && $this->within($shift, $previous, $start)) {
                return $shift;
            }
        }

        return null;
    }

    private function evaluate(TableContext $ctx, CarbonImmutable $start, int $dwell, int $party, ?string $areaId, ?TableShift $shift, bool $public): ?TableSlot
    {
        $end = $start->addMinutes($dwell);
        $windowEnd = $end->addMinutes($ctx->settings->buffer_min);

        if ($ctx->closed($start, $end)) {
            return null;
        }

        if ($public && $shift instanceof TableShift && $shift->max_covers !== null && $ctx->coversInShift($shift->id) + $party > $shift->max_covers) {
            return null;
        }

        $free = [];

        foreach ($ctx->tables as $table) {
            if ($areaId !== null && $table->areaId !== $areaId) {
                continue;
            }

            if (! $ctx->busy($table->id, $start, $windowEnd)) {
                $free[] = $table;
            }
        }

        $ids = TableAssigner::assign($free, $ctx->adjacency, $party, $ctx->settings->combine_tables, $ctx->settings->max_combined_tables);

        if ($ids !== null) {
            return new TableSlot($start, $end, $windowEnd, $shift?->id, $ids);
        }

        if ($ctx->settings->overbooking_enabled && $ctx->settings->overbooking_percent > 0 && $ctx->seatsBooked($start, $end) + $party <= (int) floor($ctx->capacity * (100 + $ctx->settings->overbooking_percent) / 100)) {
            return new TableSlot($start, $end, $windowEnd, $shift?->id, [], true);
        }

        return null;
    }

    /**
     * @return list<CarbonImmutable> pocetci boravka u smjeni (UTC)
     */
    private function starts(TableContext $ctx, TableShift $shift, int $interval): array
    {
        [$first, $last] = $shift->window($ctx->day);
        $out = [];

        for ($t = $first; $t->lessThanOrEqualTo($last); $t = $t->addMinutes(max(5, $interval))) {
            $out[] = $t->utc();
        }

        return $out;
    }

    private function context(Location $location, string $date, ?string $excludeAppointmentId): ?TableContext
    {
        $day = Row::day($date, $location->timezone);

        if (! $day instanceof CarbonImmutable) {
            return null;
        }

        $settings = TableConfig::settings($location);
        /** @var Collection<int, TableShift> $shifts */
        $shifts = TableShift::query()
            ->where('location_id', $location->id)
            ->where('weekday', $day->dayOfWeekIso)
            ->where('active', true)
            ->orderBy('starts_at')
            ->get();

        /** @var Collection<int, DiningTable> $rows */
        $rows = DiningTable::query()
            ->where('location_id', $location->id)
            ->where('active', true)
            ->whereHas('area', fn ($q) => $q->where('active', true))
            ->orderBy('position')->orderBy('label')
            ->get();

        $units = [];
        $byResource = [];

        foreach ($rows as $row) {
            $units[] = new TableUnit($row->id, $row->area_id, $row->capacity_min, $row->capacity_max, $row->combinable, $row->position, $row->label);
            $byResource[$row->resource_id] = $row->id;
        }

        $adjacency = [];

        if ($units !== []) {
            foreach (TableAdjacency::query()->whereIn('table_id', array_keys(array_column($units, null, 'id')))->get() as $pair) {
                $adjacency[$pair->table_id][] = $pair->adjacent_table_id;
                $adjacency[$pair->adjacent_table_id][] = $pair->table_id;
            }
        }

        $from = $day->utc();
        $to = $day->addDay()->addHours(12)->utc();
        $busy = [];

        if ($byResource !== []) {
            $rowsBusy = DB::table('appointment_resources as ar')
                ->join('appointments as a', 'a.id', '=', 'ar.appointment_id')
                ->whereIn('ar.resource_id', array_keys($byResource))
                ->where('ar.active', true)
                ->whereRaw('ar.slot && tstzrange(?, ?)', [$from->toIso8601String(), $to->toIso8601String()])
                ->when($excludeAppointmentId !== null, fn (Builder $q) => $q->where('a.id', '!=', $excludeAppointmentId))
                ->selectRaw('ar.resource_id as resource_id, lower(ar.slot) as s, upper(ar.slot) as e')
                ->get();

            foreach ($rowsBusy as $r) {
                $busy[$byResource[Row::str($r->resource_id)]][] = [Row::time($r->s), Row::time($r->e)];
            }

            $blocks = DB::table('resource_blocks')
                ->whereIn('resource_id', array_keys($byResource))
                ->whereRaw('slot && tstzrange(?, ?)', [$from->toIso8601String(), $to->toIso8601String()])
                ->selectRaw('resource_id, lower(slot) as s, upper(slot) as e')
                ->get();

            foreach ($blocks as $r) {
                $busy[$byResource[Row::str($r->resource_id)]][] = [Row::time($r->s), Row::time($r->e)];
            }
        }

        $closures = DB::table('location_closures')
            ->where('blocks_booking', true)
            ->where(fn (Builder $q) => $q->whereNull('location_id')->orWhere('location_id', $location->id))
            ->whereRaw('period && tstzrange(?, ?)', [$from->toIso8601String(), $to->toIso8601String()])
            ->selectRaw('lower(period) as s, upper(period) as e')
            ->get()
            ->map(fn (\stdClass $r): array => [Row::time($r->s), $r->e === null ? CarbonImmutable::now()->addYears(50) : Row::time($r->e)])
            ->values()->all();

        $reservations = DB::table('table_reservations as tr')
            ->join('appointments as a', 'a.id', '=', 'tr.appointment_id')
            ->where('tr.location_id', $location->id)
            ->whereIn('a.status', self::ACTIVE)
            ->whereRaw('a.slot && tstzrange(?, ?)', [$from->toIso8601String(), $to->toIso8601String()])
            ->when($excludeAppointmentId !== null, fn (Builder $q) => $q->where('a.id', '!=', $excludeAppointmentId))
            ->selectRaw('tr.party_size as party, tr.shift_id as shift_id, lower(a.slot) as s, upper(a.slot) as e')
            ->get()
            ->map(fn (\stdClass $r): array => ['party' => Row::int($r->party), 'shift' => $r->shift_id === null ? null : Row::str($r->shift_id), 'start' => Row::time($r->s), 'end' => Row::time($r->e)])
            ->values()->all();

        return new TableContext($day, $location->timezone, $settings, $shifts, $units, $adjacency, $busy, $closures, $reservations, array_sum(array_map(static fn (TableUnit $u): int => $u->max, $units)));
    }
}

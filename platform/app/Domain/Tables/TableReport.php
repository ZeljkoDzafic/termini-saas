<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Enums\AppointmentStatus;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\TableShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Izvjestaj popunjenosti i no-show stope za rezervacije stolova (spec 006). Definicije (odluka D14):
 *  - gosti = zbir `party_size` rezervacija koje nisu otkazane ni no-show;
 *  - popunjenost dana = gosti / (mjesta x broj aktivnih smjena tog dana);
 *  - no-show stopa = no-show / (zavrseno + no-show + prijavljeno/seated), tj. rezervacije cije je ishod poznat; walk-in se ne racuna.
 * Tenant kontekst obavezan; period najvise 366 dana.
 */
final class TableReport
{
    /**
     * @return array{days: list<array{date: string, reservations: int, covers: int, walk_ins: int, cancelled: int, no_shows: int, occupancy: float}>, totals: array{reservations: int, covers: int, walk_ins: int, cancelled: int, no_shows: int, no_show_rate: float, occupancy: float}}
     */
    public function build(Location $location, string $fromDate, string $toDate): array
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromDate, $location->timezone) ?: CarbonImmutable::now($location->timezone)->startOfDay();
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $toDate, $location->timezone) ?: $from;

        if ($to->lessThan($from)) {
            $to = $from;
        }

        if ($from->diffInDays($to) > 366) {
            $to = $from->addDays(366);
        }

        $rows = DB::table('table_reservations as tr')
            ->join('appointments as a', 'a.id', '=', 'tr.appointment_id')
            ->where('tr.location_id', $location->id)
            ->whereRaw('lower(a.slot) >= ? AND lower(a.slot) < ?', [$from->utc()->toIso8601String(), $to->addDay()->utc()->toIso8601String()])
            ->selectRaw('lower(a.slot) as s, a.status as status, tr.party_size as party, tr.channel as channel')
            ->get();

        $seats = (int) DiningTable::query()->where('location_id', $location->id)->where('active', true)->sum('capacity_max');
        $shiftsPerWeekday = TableShift::query()->where('location_id', $location->id)->where('active', true)->get()->groupBy('weekday')->map->count();

        $days = [];

        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            $days[$d->toDateString()] = ['date' => $d->toDateString(), 'reservations' => 0, 'covers' => 0, 'walk_ins' => 0, 'cancelled' => 0, 'no_shows' => 0, 'occupancy' => 0.0, '_served' => 0, '_known' => 0, '_weekday' => $d->dayOfWeekIso];
        }

        foreach ($rows as $row) {
            $key = CarbonImmutable::parse((string) $row->s)->setTimezone($location->timezone)->toDateString();

            if (! isset($days[$key])) {
                continue;
            }

            $status = (string) $row->status;
            $party = (int) $row->party;
            $walkIn = (string) $row->channel === 'walk_in';

            if ($status === AppointmentStatus::Cancelled->value) {
                $days[$key]['cancelled']++;

                continue;
            }

            if ($status === AppointmentStatus::NoShow->value) {
                $days[$key]['no_shows']++;
                $days[$key]['_known']++;

                continue;
            }

            if ($walkIn) {
                $days[$key]['walk_ins']++;
            } else {
                $days[$key]['reservations']++;
            }

            $days[$key]['covers'] += $party;

            if (! $walkIn && in_array($status, [AppointmentStatus::Completed->value, AppointmentStatus::InProgress->value, AppointmentStatus::CheckedIn->value], true)) {
                $days[$key]['_known']++;
            }
        }

        $out = [];
        $totals = ['reservations' => 0, 'covers' => 0, 'walk_ins' => 0, 'cancelled' => 0, 'no_shows' => 0, 'no_show_rate' => 0.0, 'occupancy' => 0.0];
        $known = 0;
        $capacity = 0;

        foreach ($days as $day) {
            $dayShifts = (int) ($shiftsPerWeekday[$day['_weekday']] ?? 0);
            $dayCapacity = $seats * $dayShifts;
            $occupancy = $dayCapacity > 0 ? round(min(1.0, $day['covers'] / $dayCapacity) * 100, 1) : 0.0;
            $out[] = ['date' => $day['date'], 'reservations' => $day['reservations'], 'covers' => $day['covers'], 'walk_ins' => $day['walk_ins'], 'cancelled' => $day['cancelled'], 'no_shows' => $day['no_shows'], 'occupancy' => $occupancy];

            foreach (['reservations', 'covers', 'walk_ins', 'cancelled', 'no_shows'] as $k) {
                $totals[$k] += $day[$k];
            }

            $known += $day['_known'];
            $capacity += $dayCapacity;
        }

        $totals['no_show_rate'] = $known > 0 ? round($totals['no_shows'] / $known * 100, 1) : 0.0;
        $totals['occupancy'] = $capacity > 0 ? round(min(1.0, $totals['covers'] / $capacity) * 100, 1) : 0.0;

        return ['days' => $out, 'totals' => $totals];
    }
}

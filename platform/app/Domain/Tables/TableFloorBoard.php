<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\TableReservation;
use App\Models\TableShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pregled sale za osoblje (spec 006): plan stolova po zonama sa statusom stola za dan i smjenu (slobodan / rezervisan / seated / zavrsen),
 * dnevna lista rezervacija i kapacitet po smjeni. Samo citanje; promjene idu kroz TableReservationService. Tenant kontekst obavezan.
 */
final class TableFloorBoard
{
    public const string FREE = 'free';

    public const string RESERVED = 'reserved';

    public const string ARRIVED = 'arrived';

    public const string SEATED = 'seated';

    public const string COMPLETED = 'completed';

    /**
     * @return array{areas: list<array{id: string, name: string, tables: list<array{id: string, label: string, capacity_min: int, capacity_max: int, status: string, grid_x: int|null, grid_y: int|null, bookings: list<array{appointment_id: string, time: string, party: int, name: string, status: string}>}>}>, unassigned: list<array{appointment_id: string, time: string, party: int, name: string, status: string}>}
     */
    public function plan(Location $location, string $date, ?string $shiftId = null): array
    {
        [$from, $to] = $this->window($location, $date, $shiftId);
        $tables = DiningTable::query()->where('location_id', $location->id)->orderBy('position')->orderBy('label')->get();
        /** @var array<string, string> $byResource */
        $byResource = $tables->pluck('id', 'resource_id')->all();

        /** @var Collection<int, \stdClass> $rows */
        $rows = $byResource === [] ? collect() : DB::table('appointment_resources as ar')
            ->join('appointments as a', 'a.id', '=', 'ar.appointment_id')
            ->join('table_reservations as tr', 'tr.appointment_id', '=', 'a.id')
            ->whereIn('ar.resource_id', array_keys($byResource))
            ->where(fn (Builder $q) => $q->where('ar.active', true)->orWhere('a.status', AppointmentStatus::Completed->value))
            ->whereIn('a.status', [AppointmentStatus::Requested->value, AppointmentStatus::Held->value, AppointmentStatus::Confirmed->value, AppointmentStatus::CheckedIn->value, AppointmentStatus::InProgress->value, AppointmentStatus::Completed->value])
            ->whereRaw('lower(a.slot) >= ? AND lower(a.slot) < ?', [$from->toIso8601String(), $to->toIso8601String()])
            ->selectRaw('ar.resource_id as resource_id, a.id as appointment_id, a.status as status, a.patient_identity_id as patient, lower(a.slot) as s, tr.party_size as party')
            ->orderByRaw('lower(a.slot)')
            ->get();

        $names = $this->names(array_values(array_map(Row::str(...), $rows->pluck('patient')->filter()->unique()->values()->all())));
        $perTable = [];

        foreach ($rows as $row) {
            $perTable[$byResource[Row::str($row->resource_id)]][] = $this->bookingRow($row, $location, $names);
        }

        $areas = [];

        foreach (DiningArea::query()->where('location_id', $location->id)->orderBy('position')->orderBy('name')->get() as $area) {
            $areaTables = [];

            foreach ($tables->where('area_id', $area->id) as $table) {
                $bookings = $perTable[$table->id] ?? [];
                $areaTables[] = [
                    'id' => $table->id,
                    'label' => $table->label,
                    'capacity_min' => $table->capacity_min,
                    'capacity_max' => $table->capacity_max,
                    'status' => $table->active ? self::statusOf($bookings) : self::FREE,
                    'grid_x' => $table->grid_x,
                    'grid_y' => $table->grid_y,
                    'bookings' => $bookings,
                ];
            }

            $areas[] = ['id' => $area->id, 'name' => $area->name, 'tables' => $areaTables];
        }

        return ['areas' => $areas, 'unassigned' => $this->unassigned($location, $from, $to)];
    }

    /**
     * Dnevna lista rezervacija stola (svi statusi), po vremenu.
     *
     * @return list<array{appointment_id: string, time: string, party: int, name: string, status: string, tables: string, occasion: string|null, notes: string|null, channel: string, overbooked: bool}>
     */
    public function dayList(Location $location, string $date, ?string $shiftId = null): array
    {
        [$from, $to] = $this->window($location, $date, $shiftId);

        $appointments = Appointment::query()
            ->where('location_id', $location->id)
            ->whereHas('tableReservation')
            ->whereRaw('lower(slot) >= ? AND lower(slot) < ?', [$from->toIso8601String(), $to->toIso8601String()])
            ->with(['tableReservation', 'resources.resource'])
            ->orderByRaw('lower(slot)')
            ->get();

        $names = $this->names(array_values(array_map(Row::str(...), $appointments->pluck('patient_identity_id')->filter()->unique()->values()->all())));
        $out = [];

        foreach ($appointments as $a) {
            $reservation = $a->tableReservation;

            if (! $reservation instanceof TableReservation) {
                continue;
            }

            $labels = DiningTable::query()->whereIn('resource_id', $a->resources->pluck('resource_id')->all())->orderBy('label')->pluck('label')->all();
            $start = $a->slot->start;

            $out[] = [
                'appointment_id' => $a->id,
                'time' => $start !== null ? $start->setTimezone($location->timezone)->format('H:i') : '',
                'party' => $reservation->party_size,
                'name' => $a->patient_identity_id !== null ? ($names[$a->patient_identity_id] ?? '') : '',
                'status' => $a->status->value,
                'tables' => implode(', ', array_map(Row::str(...), $labels)),
                'occasion' => $reservation->occasion,
                'notes' => EncryptedBinary::decrypt($reservation->notes_enc),
                'channel' => $reservation->channel,
                'overbooked' => $reservation->overbooked,
            ];
        }

        return $out;
    }

    /**
     * Kapacitet po smjeni za dan: broj rezervacija, gosti, najveci broj gostiju (`max_covers`), mjesta i popunjenost.
     *
     * @return list<array{id: string, name: string, starts_at: string, ends_at: string, reservations: int, covers: int, max_covers: int|null, seats: int, occupancy: float}>
     */
    public function shiftCapacity(Location $location, string $date): array
    {
        $day = Row::day($date, $location->timezone);

        if (! $day instanceof CarbonImmutable) {
            return [];
        }

        $seats = (int) DiningTable::query()->where('location_id', $location->id)->where('active', true)->sum('capacity_max');
        $out = [];

        foreach (TableShift::query()->where('location_id', $location->id)->where('weekday', $day->dayOfWeekIso)->where('active', true)->orderBy('starts_at')->get() as $shift) {
            $from = $day->setTimeFromTimeString($shift->starts_at)->utc();
            $to = $day->setTimeFromTimeString($shift->ends_at)->utc();
            $row = DB::table('table_reservations as tr')
                ->join('appointments as a', 'a.id', '=', 'tr.appointment_id')
                ->where('tr.location_id', $location->id)
                ->whereIn('a.status', [AppointmentStatus::Requested->value, AppointmentStatus::Held->value, AppointmentStatus::Confirmed->value, AppointmentStatus::CheckedIn->value, AppointmentStatus::InProgress->value, AppointmentStatus::Completed->value])
                ->whereRaw('lower(a.slot) >= ? AND lower(a.slot) <= ?', [$from->toIso8601String(), $to->toIso8601String()])
                ->selectRaw('COUNT(*) as n, COALESCE(SUM(tr.party_size), 0) as covers')
                ->first();
            $covers = Row::int($row->covers ?? 0);

            $out[] = [
                'id' => $shift->id,
                'name' => $shift->name,
                'starts_at' => substr($shift->starts_at, 0, 5),
                'ends_at' => substr($shift->ends_at, 0, 5),
                'reservations' => Row::int($row->n ?? 0),
                'covers' => $covers,
                'max_covers' => $shift->max_covers,
                'seats' => $seats,
                'occupancy' => $seats > 0 ? round(min(1.0, $covers / $seats) * 100, 1) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{status: string}>  $bookings
     */
    public static function statusOf(array $bookings): string
    {
        $statuses = array_column($bookings, 'status');

        return match (true) {
            in_array(AppointmentStatus::InProgress->value, $statuses, true) => self::SEATED,
            in_array(AppointmentStatus::CheckedIn->value, $statuses, true) => self::ARRIVED,
            array_intersect([AppointmentStatus::Confirmed->value, AppointmentStatus::Held->value, AppointmentStatus::Requested->value], $statuses) !== [] => self::RESERVED,
            in_array(AppointmentStatus::Completed->value, $statuses, true) => self::COMPLETED,
            default => self::FREE,
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(Location $location, string $date, ?string $shiftId): array
    {
        $day = Row::day($date, $location->timezone) ?? CarbonImmutable::now($location->timezone)->startOfDay();
        $shift = $shiftId !== null ? TableShift::query()->where('location_id', $location->id)->find($shiftId) : null;

        if ($shift instanceof TableShift) {
            return [$day->setTimeFromTimeString($shift->starts_at)->utc(), $day->setTimeFromTimeString($shift->ends_at)->utc()->addMinute()];
        }

        return [$day->utc(), $day->addDay()->utc()];
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (PatientIdentity::query()->whereIn('id', $ids)->get() as $identity) {
            $names[$identity->id] = EncryptedBinary::decrypt($identity->legal_name_enc) ?? '';
        }

        return $names;
    }

    /**
     * @param  array<string, string>  $names
     * @return array{appointment_id: string, time: string, party: int, name: string, status: string}
     */
    private function bookingRow(\stdClass $row, Location $location, array $names): array
    {
        return [
            'appointment_id' => Row::str($row->appointment_id),
            'time' => Row::time($row->s)->setTimezone($location->timezone)->format('H:i'),
            'party' => Row::int($row->party),
            'name' => $row->patient !== null ? ($names[Row::str($row->patient)] ?? '') : '',
            'status' => Row::str($row->status),
        ];
    }

    /**
     * Rezervacije bez dodijeljenog stola (overbooking) u prozoru.
     *
     * @return list<array{appointment_id: string, time: string, party: int, name: string, status: string}>
     */
    private function unassigned(Location $location, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('table_reservations as tr')
            ->join('appointments as a', 'a.id', '=', 'tr.appointment_id')
            ->where('tr.location_id', $location->id)
            ->whereIn('a.status', [AppointmentStatus::Requested->value, AppointmentStatus::Held->value, AppointmentStatus::Confirmed->value, AppointmentStatus::CheckedIn->value])
            ->whereRaw('lower(a.slot) >= ? AND lower(a.slot) < ?', [$from->toIso8601String(), $to->toIso8601String()])
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('appointment_resources as ar')->whereColumn('ar.appointment_id', 'a.id')->where('ar.active', true))
            ->selectRaw('a.id as appointment_id, a.status as status, a.patient_identity_id as patient, lower(a.slot) as s, tr.party_size as party')
            ->orderByRaw('lower(a.slot)')
            ->get();
        $names = $this->names(array_values(array_map(Row::str(...), $rows->pluck('patient')->filter()->unique()->values()->all())));

        return array_values($rows->map(fn (\stdClass $r): array => $this->bookingRow($r, $location, $names))->all());
    }
}

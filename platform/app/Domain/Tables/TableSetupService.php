<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\Resource;
use App\Models\TableAdjacency;
use App\Models\TableDwellRule;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Postavljanje sale lokacije (spec 006): zone, stolovi (+ resurs `table`), susjedni stolovi, smjene, trajanje boravka i podesavanja, kao jedna
 * transakcija iz forme osoblja. Stol sa istorijom rezervacija se nikad ne brise nego deaktivira (kriticni poslovni zapisi, AGENTS.md pravilo 4).
 * Tenant kontekst obavezan; autorizaciju (vlasnik) provjerava pozivalac.
 */
final class TableSetupService
{
    private const array SETTING_KEYS = ['slot_interval_min', 'buffer_min', 'default_dwell_min', 'max_party_size', 'min_notice_minutes', 'max_advance_days', 'combine_tables', 'max_combined_tables', 'overbooking_enabled', 'overbooking_percent', 'auto_confirm', 'waitlist_enabled', 'deposit_enabled', 'deposit_per_person', 'deposit_min_party', 'no_show_grace_minutes', 'guest_matching_enabled'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed>
     */
    public function load(Location $location): array
    {
        $settings = TableConfig::settings($location);

        $pairs = [];

        foreach (TableAdjacency::query()->get() as $pair) {
            $pairs[$pair->table_id][] = $pair->adjacent_table_id;
            $pairs[$pair->adjacent_table_id][] = $pair->table_id;
        }

        return [
            'enabled' => $location->table_booking_enabled,
            ...$settings->only(self::SETTING_KEYS),
            'areas' => DiningArea::query()->where('location_id', $location->id)->orderBy('position')->orderBy('name')->get()->map(fn (DiningArea $a): array => ['id' => $a->id, 'name' => $a->name, 'position' => $a->position, 'active' => $a->active])->all(),
            'tables' => DiningTable::query()->where('location_id', $location->id)->orderBy('position')->orderBy('label')->get()->map(fn (DiningTable $t): array => [
                'id' => $t->id, 'label' => $t->label, 'area_id' => $t->area_id, 'capacity_min' => $t->capacity_min, 'capacity_max' => $t->capacity_max,
                'combinable' => $t->combinable, 'active' => $t->active, 'position' => $t->position, 'grid_x' => $t->grid_x, 'grid_y' => $t->grid_y, 'adjacent' => array_values(array_unique($pairs[$t->id] ?? [])),
            ])->all(),
            'shifts' => TableShift::query()->where('location_id', $location->id)->orderBy('weekday')->orderBy('starts_at')->get()->map(fn (TableShift $s): array => [
                'id' => $s->id, 'weekday' => $s->weekday, 'name' => $s->name, 'starts_at' => substr($s->starts_at, 0, 5), 'last_seating_at' => substr($s->last_seating_at, 0, 5), 'ends_at' => substr($s->ends_at, 0, 5), 'max_covers' => $s->max_covers, 'active' => $s->active,
            ])->all(),
            'dwell' => TableDwellRule::query()->where('location_id', $location->id)->orderBy('party_min')->get()->map(fn (TableDwellRule $r): array => ['party_min' => $r->party_min, 'party_max' => $r->party_max, 'duration_min' => $r->duration_min])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  oblik kao u load()
     *
     * @throws TableRuleException kad pravila trajanja boravka ili smjena nisu ispravna
     */
    public function save(Location $location, array $data, ?string $actorUserId = null): void
    {
        try {
            DB::transaction(function () use ($location, $data): void {
                $location->forceFill(['table_booking_enabled' => ($data['enabled'] ?? false) === true])->save();
                $this->saveSettings($location, $data);
                $areaIds = $this->saveAreas($location, $this->rows($data['areas'] ?? []));
                $tableIds = $this->saveTables($location, $this->rows($data['tables'] ?? []), $areaIds);
                $this->saveAdjacency($location, $this->rows($data['tables'] ?? []), $tableIds);
                $this->saveShifts($location, $this->rows($data['shifts'] ?? []));
                $this->saveDwell($location, $this->rows($data['dwell'] ?? []));
            });
        } catch (QueryException $e) {
            // Preklapanje raspona velicine drustva u pravilima boravka (EXCLUDE) ili nepoznat/duplikat oznake stola.
            throw new TableRuleException('invalid_configuration');
        }

        $this->audit->record(new AuditEvent(
            action: 'table_setup.saved',
            resourceType: 'locations',
            resourceId: $location->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['tables' => count($this->rows($data['tables'] ?? [])), 'shifts' => count($this->rows($data['shifts'] ?? [])), 'enabled' => ($data['enabled'] ?? false) === true],
            actorUserId: $actorUserId,
            actingOrganizationId: $location->organization_id,
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveSettings(Location $location, array $data): void
    {
        $values = [];

        foreach (self::SETTING_KEYS as $key) {
            $values[$key] = $data[$key] ?? TableConfig::DEFAULTS[$key];
        }

        if (($values['deposit_per_person'] ?? null) === '' || (is_numeric($values['deposit_per_person']) && (float) $values['deposit_per_person'] <= 0)) {
            $values['deposit_per_person'] = null;
        }

        TableSetting::query()->updateOrCreate(['location_id' => $location->id], ['organization_id' => $location->organization_id, ...$values]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string> id-ovi zona koje ostaju
     */
    private function saveAreas(Location $location, array $rows): array
    {
        $keep = [];

        foreach ($rows as $i => $row) {
            $attrs = ['name' => trim($this->str($row['name'] ?? '')), 'position' => $this->int($row['position'] ?? $i, $i), 'active' => ($row['active'] ?? true) !== false];
            $id = $this->str($row['id'] ?? '');
            $area = $id !== '' ? DiningArea::query()->where('location_id', $location->id)->find($id) : null;

            if ($area instanceof DiningArea) {
                $area->forceFill($attrs)->save();
            } else {
                $area = DiningArea::create([...$attrs, 'organization_id' => $location->organization_id, 'location_id' => $location->id]);
            }

            $keep[] = $area->id;
        }

        foreach (DiningArea::query()->where('location_id', $location->id)->whereNotIn('id', $keep)->get() as $removed) {
            if (DiningTable::query()->where('area_id', $removed->id)->exists()) {
                $removed->forceFill(['active' => false])->save();
            } else {
                $removed->delete();
            }
        }

        return $keep;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $areaIds
     * @return array<string, string> kljuc reda (id ili "new:<indeks>") => id stola
     */
    private function saveTables(Location $location, array $rows, array $areaIds): array
    {
        $keep = [];
        $keys = [];
        $fallbackArea = $areaIds[0] ?? null;

        foreach ($rows as $i => $row) {
            $max = max(1, min(100, $this->int($row['capacity_max'] ?? 2, 2)));
            $attrs = [
                'label' => trim($this->str($row['label'] ?? '')),
                'area_id' => in_array($this->str($row['area_id'] ?? ''), $areaIds, true) ? $this->str($row['area_id']) : $fallbackArea,
                'capacity_min' => max(1, min($max, $this->int($row['capacity_min'] ?? 1, 1))),
                'capacity_max' => $max,
                'combinable' => ($row['combinable'] ?? true) !== false,
                'active' => ($row['active'] ?? true) !== false,
                'position' => $this->int($row['position'] ?? $i, $i),
            ];

            if (array_key_exists('grid_x', $row) || array_key_exists('grid_y', $row)) {
                $attrs['grid_x'] = $this->coordinate($row['grid_x'] ?? null);
                $attrs['grid_y'] = $this->coordinate($row['grid_y'] ?? null);
            }

            if ($attrs['area_id'] === null || $attrs['label'] === '') {
                throw new TableRuleException('invalid_configuration');
            }

            $id = $this->str($row['id'] ?? '');
            $table = $id !== '' ? DiningTable::query()->where('location_id', $location->id)->find($id) : null;

            if ($table instanceof DiningTable) {
                $table->forceFill($attrs)->save();
                Resource::query()->whereKey($table->resource_id)->update(['name' => $attrs['label'], 'active' => $attrs['active']]);
            } else {
                $resource = Resource::create([
                    'organization_id' => $location->organization_id,
                    'location_id' => $location->id,
                    'resource_type' => 'table',
                    'name' => $attrs['label'],
                    'capabilities' => ['table'],
                    'active' => $attrs['active'],
                ]);
                $table = DiningTable::create([...$attrs, 'organization_id' => $location->organization_id, 'location_id' => $location->id, 'resource_id' => $resource->id]);
            }

            $keep[] = $table->id;
            $keys[$id !== '' ? $id : 'new:'.$i] = $table->id;
        }

        foreach (DiningTable::query()->where('location_id', $location->id)->whereNotIn('id', $keep)->get() as $removed) {
            $used = DB::table('appointment_resources')->where('resource_id', $removed->resource_id)->exists();

            if ($used) {
                $removed->forceFill(['active' => false])->save();
                Resource::query()->whereKey($removed->resource_id)->update(['active' => false]);
            } else {
                $resourceId = $removed->resource_id;
                $removed->delete();
                Resource::query()->whereKey($resourceId)->delete();
            }
        }

        return $keys;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $tableIds
     */
    private function saveAdjacency(Location $location, array $rows, array $tableIds): void
    {
        $all = DiningTable::query()->where('location_id', $location->id)->pluck('id')->all();
        TableAdjacency::query()->whereIn('table_id', $all)->delete();
        $pairs = [];

        foreach ($rows as $i => $row) {
            $id = $this->str($row['id'] ?? '');
            $self = $tableIds[$id !== '' ? $id : 'new:'.$i] ?? null;

            foreach (is_array($row['adjacent'] ?? null) ? $row['adjacent'] : [] as $other) {
                $otherId = is_string($other) ? ($tableIds[$other] ?? $other) : null;

                if ($self === null || $otherId === null || $otherId === $self || ! in_array($otherId, $all, true)) {
                    continue;
                }

                [$a, $b] = $self < $otherId ? [$self, $otherId] : [$otherId, $self];
                $pairs[$a.'|'.$b] = [$a, $b];
            }
        }

        foreach ($pairs as [$a, $b]) {
            TableAdjacency::create(['organization_id' => $location->organization_id, 'table_id' => $a, 'adjacent_table_id' => $b]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function saveShifts(Location $location, array $rows): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $starts = $this->time($row['starts_at'] ?? '');
            $last = $this->time($row['last_seating_at'] ?? '');
            $ends = $this->time($row['ends_at'] ?? '');
            $weekday = $this->int($row['weekday'] ?? 1, 1);

            if ($starts === null || $last === null || $ends === null || $weekday < 1 || $weekday > 7 || ! $this->shiftWindowValid($starts, $last, $ends)) {
                throw new TableRuleException('invalid_configuration');
            }

            $attrs = [
                'weekday' => $weekday,
                'name' => trim($this->str($row['name'] ?? '')) !== '' ? trim($this->str($row['name'])) : '-',
                'starts_at' => $starts,
                'last_seating_at' => $last,
                'ends_at' => $ends,
                'max_covers' => isset($row['max_covers']) && is_numeric($row['max_covers']) && (int) $row['max_covers'] > 0 ? (int) $row['max_covers'] : null,
                'active' => ($row['active'] ?? true) !== false,
            ];
            $id = $this->str($row['id'] ?? '');
            $shift = $id !== '' ? TableShift::query()->where('location_id', $location->id)->find($id) : null;

            if ($shift instanceof TableShift) {
                $shift->forceFill($attrs)->save();
            } else {
                $shift = TableShift::create([...$attrs, 'organization_id' => $location->organization_id, 'location_id' => $location->id]);
            }

            $keep[] = $shift->id;
        }

        TableShift::query()->where('location_id', $location->id)->whereNotIn('id', $keep)->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function saveDwell(Location $location, array $rows): void
    {
        TableDwellRule::query()->where('location_id', $location->id)->delete();

        foreach ($rows as $row) {
            $min = $this->int($row['party_min'] ?? 1, 1);
            $max = $this->int($row['party_max'] ?? $min, $min);

            if ($min > $max) {
                throw new TableRuleException('invalid_configuration');
            }

            TableDwellRule::create([
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'party_min' => $min,
                'party_max' => $max,
                'duration_min' => $this->int($row['duration_min'] ?? 90, 90),
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $value): array
    {
        $out = [];

        foreach (is_array($value) ? $value : [] as $row) {
            if (is_array($row)) {
                $clean = [];

                foreach ($row as $k => $v) {
                    $clean[(string) $k] = $v;
                }

                $out[] = $clean;
            }
        }

        return $out;
    }

    private function str(mixed $v): string
    {
        return is_string($v) ? $v : (is_scalar($v) ? (string) $v : '');
    }

    private function int(mixed $v, int $default): int
    {
        return is_numeric($v) ? (int) $v : $default;
    }

    /** Isto pravilo kao CHECK u bazi: ista smjena ili preko ponoci (`ends < starts`), tada je zadnje sjedanje uvece ili poslije ponoci. */
    private function shiftWindowValid(string $starts, string $last, string $ends): bool
    {
        if ($starts <= $ends) {
            return $starts <= $last && $last <= $ends;
        }

        return $last >= $starts || $last <= $ends;
    }

    private function coordinate(mixed $v): ?int
    {
        return is_numeric($v) && $v !== '' ? max(0, min(100, (int) round((float) $v))) : null;
    }

    /**
     * Postavlja stolove na crtez sale (mreza 0-100 po osi; drag and drop u panelu). Samo stolovi te lokacije; ostalo se ignorise.
     *
     * @param  array<string, array{0: int|float|string|null, 1: int|float|string|null}>  $positions  id stola => [x, y]; null ukida polozaj
     */
    public function place(Location $location, array $positions, ?string $actorUserId = null): int
    {
        $n = 0;

        DB::transaction(function () use ($location, $positions, &$n): void {
            foreach (DiningTable::query()->where('location_id', $location->id)->whereIn('id', array_keys($positions))->get() as $table) {
                [$x, $y] = $positions[$table->id];
                $table->forceFill(['grid_x' => $this->coordinate($x), 'grid_y' => $this->coordinate($y)])->save();
                $n++;
            }
        });

        if ($n > 0) {
            $this->audit->record(new AuditEvent(
                action: 'table_layout.updated',
                resourceType: 'locations',
                resourceId: $location->id,
                patientIdentityId: null,
                purpose: 'administration',
                consentGrantId: null,
                result: 'success',
                context: ['tables' => $n],
                actorUserId: $actorUserId,
                actingOrganizationId: $location->organization_id,
            ));
        }

        return $n;
    }

    private function time(mixed $v): ?string
    {
        $s = $this->str($v);

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s) !== 1) {
            return null;
        }

        return substr($s, 0, 5).':00';
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\Appointment;
use App\Models\Location;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Detaljan izvjestaj termina po usluzi, osoblju ili lokaciji (spec 001 T602): ukupno, zavrseno, otkazano, nedolasci
 * i stopa nedolazaka u periodu. Samo agregati (bez imena klijenata). Upiti idu kroz tenant-scoped modele.
 *
 * Grupni termin je jedan red u `appointments` (sesija), pa se broji kao jedan termin.
 *
 * @phpstan-type Row array{label: string, total: int, completed: int, cancelled: int, no_show: int, no_show_rate: string}
 */
final class AppointmentBreakdownReport
{
    public const array DIMENSIONS = ['service' => 'service_id', 'provider' => 'provider_id', 'location' => 'location_id'];

    /**
     * @return list<Row>
     */
    public function for(string $dimension, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = self::DIMENSIONS[$dimension] ?? throw new InvalidArgumentException("Nepoznata dimenzija izvjestaja: {$dimension}");

        $rows = Appointment::query()
            ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$from->utc(), $to->utc()])
            ->toBase()
            ->selectRaw(
                "{$column} as key, count(*) as total, "
                ."count(*) filter (where status = 'completed') as completed, "
                ."count(*) filter (where status = 'cancelled') as cancelled, "
                ."count(*) filter (where status = 'no_show') as no_show"
            )
            ->groupBy($column)
            ->get();

        $labels = $this->labels($dimension);
        $result = [];

        foreach ($rows as $row) {
            $key = is_string($row->key ?? null) ? $row->key : null;
            $total = is_numeric($row->total ?? null) ? (int) $row->total : 0;
            $noShow = is_numeric($row->no_show ?? null) ? (int) $row->no_show : 0;
            $result[] = [
                'label' => $key !== null ? ($labels[$key] ?? '—') : '—',
                'total' => $total,
                'completed' => is_numeric($row->completed ?? null) ? (int) $row->completed : 0,
                'cancelled' => is_numeric($row->cancelled ?? null) ? (int) $row->cancelled : 0,
                'no_show' => $noShow,
                'no_show_rate' => $total > 0 ? number_format($noShow / $total * 100, 1, '.', '') : '0.0',
            ];
        }

        usort($result, static fn (array $a, array $b): int => [$b['total'], $a['label']] <=> [$a['total'], $b['label']]);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function labels(string $dimension): array
    {
        /** @var array<string, string> $labels */
        $labels = match ($dimension) {
            'service' => Service::query()->pluck('name', 'id')->map(fn (mixed $v): string => is_string($v) ? $v : '—')->all(),
            'provider' => Provider::query()->get()->mapWithKeys(fn (Provider $p): array => [$p->id => (string) $p->display_name])->all(),
            default => Location::query()->pluck('name', 'id')->map(fn (mixed $v): string => is_string($v) ? $v : '—')->all(),
        };

        return $labels;
    }
}

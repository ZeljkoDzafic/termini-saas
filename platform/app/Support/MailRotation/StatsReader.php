<?php

namespace App\Support\MailRotation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Reads mail_rotation_stats for the admin page: per day / provider history, totals, class split. */
class StatsReader
{
    /** Outcomes counted as delivered to a provider; everything else except 'rejected_*' is a failure. */
    public const SENT = 'sent';

    /**
     * @return array{
     *   days: list<array{date:string, sent:int, failed:int, rejected:int, providers: array<string, array{sent:int, failed:int}>}>,
     *   providers: list<string>,
     *   by_priority: array<string, array{sent:int, failed:int}>,
     *   totals: array{sent:int, failed:int, rejected:int},
     *   max_day: int
     * }
     */
    public function history(int $days = 30): array
    {
        $tz = Cast::string(config('mail_rotation.timezone', 'UTC'));
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays($days - 1);

        $rows = DB::table('mail_rotation_stats')
            ->where('bucket_hour', '>=', $from->utc())
            ->get(['provider', 'bucket_hour', 'priority', 'outcome', 'count']);

        /** @var array<string, array{date:string, sent:int, failed:int, rejected:int, providers: array<string, array{sent:int, failed:int}>}> $series */
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $series[$from->addDays($i)->format('Y-m-d')] = ['date' => $from->addDays($i)->format('Y-m-d'), 'sent' => 0, 'failed' => 0, 'rejected' => 0, 'providers' => []];
        }

        $providers = [];
        $byPriority = [];
        $totals = ['sent' => 0, 'failed' => 0, 'rejected' => 0];
        foreach ($rows as $r) {
            $day = CarbonImmutable::parse(Cast::string($r->bucket_hour), 'UTC')->setTimezone($tz)->format('Y-m-d');
            if (! isset($series[$day])) {
                continue;
            }
            $kind = $this->kind(Cast::string($r->outcome));
            if ($kind === null) {
                continue;
            }
            $n = Cast::int($r->count);
            $providers[Cast::string($r->provider)] = true;
            $series[$day][$kind] += $n;
            $totals[$kind] += $n;
            if ($kind !== 'rejected') {
                $slot = $series[$day]['providers'][Cast::string($r->provider)] ?? ['sent' => 0, 'failed' => 0];
                $slot[$kind] += $n;
                $series[$day]['providers'][Cast::string($r->provider)] = $slot;
                $p = $byPriority[Cast::string($r->priority)] ?? ['sent' => 0, 'failed' => 0];
                $p[$kind] += $n;
                $byPriority[Cast::string($r->priority)] = $p;
            }
        }
        $list = [];
        $max = 1;
        foreach ($series as $d) {
            $list[] = $d;
            $max = max($max, $d['sent'] + $d['failed']);
        }
        $names = array_keys($providers);
        sort($names);

        return [
            'days' => $list,
            'providers' => $names,
            'by_priority' => $byPriority,
            'totals' => $totals,
            'max_day' => $max,
        ];
    }

    /** @return array<string, array{hour:int, day:int, month:int}> messages sent per provider in the current hour / day / month */
    public function sentNow(): array
    {
        $tz = Cast::string(config('mail_rotation.timezone', 'UTC'));
        $now = CarbonImmutable::now($tz);
        $out = [];
        $rows = DB::table('mail_rotation_stats')
            ->where('outcome', self::SENT)
            ->where('bucket_hour', '>=', $now->startOfMonth()->utc())
            ->get(['provider', 'bucket_hour', 'count']);
        foreach ($rows as $r) {
            $at = CarbonImmutable::parse(Cast::string($r->bucket_hour), 'UTC')->setTimezone($tz);
            $slot = $out[Cast::string($r->provider)] ?? ['hour' => 0, 'day' => 0, 'month' => 0];
            $slot['month'] += Cast::int($r->count);
            $slot['day'] += $at->isSameDay($now) ? Cast::int($r->count) : 0;
            $slot['hour'] += $at->format('YmdH') === $now->format('YmdH') ? Cast::int($r->count) : 0;
            $out[Cast::string($r->provider)] = $slot;
        }

        return $out;
    }

    /** @return 'sent'|'failed'|'rejected'|null */
    private function kind(string $outcome): ?string
    {
        return match (true) {
            $outcome === self::SENT => 'sent',
            $outcome === 'failed_rejected', str_starts_with($outcome, 'rejected') => 'rejected',
            str_starts_with($outcome, 'failed_') => 'failed',
            default => null, // all_unavailable is not a provider outcome
        };
    }
}

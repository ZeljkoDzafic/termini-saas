<?php

namespace App\Support\MailRotation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Persists send outcomes as aggregate counters in mail_rotation_stats (hourly buckets, UTC).
 * Best effort: a statistics failure must never stop or fail a mail, so errors are swallowed
 * (and logged without details).
 */
class StatsRecorder
{
    public function record(string $provider, string $outcome, MessagePriority $priority, int $durationMs): void
    {
        if (! config('mail_rotation.stats.enabled', true) || $provider === '-') {
            return;
        }

        try {
            DB::table('mail_rotation_stats')->upsert(
                [[
                    'provider' => $provider,
                    'bucket_hour' => CarbonImmutable::now('UTC')->startOfHour()->format('Y-m-d H:i:sP'),
                    'priority' => $priority->value,
                    'outcome' => $outcome,
                    'count' => 1,
                    'duration_ms_total' => $durationMs,
                    'created_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
                    'updated_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
                ]],
                ['provider', 'bucket_hour', 'priority', 'outcome'],
                [
                    'count' => DB::raw('mail_rotation_stats.count + 1'),
                    'duration_ms_total' => DB::raw('mail_rotation_stats.duration_ms_total + excluded.duration_ms_total'),
                    'updated_at' => DB::raw('excluded.updated_at'),
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('mail_rotation.stats_failed', ['error' => class_basename($e)]);
        }
    }

    /** Delete aggregates older than $days (default: config mail_rotation.stats.retention_days). */
    public function prune(?int $days = null): int
    {
        $days ??= Cast::int(config('mail_rotation.stats.retention_days', 400));

        return DB::table('mail_rotation_stats')->where('bucket_hour', '<', CarbonImmutable::now('UTC')->subDays($days))->delete();
    }
}

<?php

namespace App\Support\MailRotation;

use Carbon\CarbonImmutable;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;

/**
 * Per-provider counters for day / hour / month, kept in the cache (Redis in production) under
 * keys that contain the period bucket, so a reset is just a new key. reserve() is serialised per
 * provider with Cache::lock, so parallel workers cannot overshoot a limit.
 *
 * The limit used is floor(limit * safety_margin); critical mail may use all of it, normal mail
 * all but the reserved share, bulk mail only the (small) bulk share.
 */
class QuotaStore
{
    public const PERIODS = ['hour', 'day', 'month'];

    public function __construct(private readonly CacheFactory $cache) {}

    public function store(): Repository
    {
        return $this->cache->store(Cast::nullableString(config('mail_rotation.cache_store')));
    }

    private function locks(): LockProvider
    {
        $repository = $this->store();
        $store = $repository instanceof CacheRepository ? $repository->getStore() : null;
        if (! $store instanceof LockProvider) {
            throw new \RuntimeException('The mail rotation cache store must support atomic locks (redis, database, file or array).');
        }

        return $store;
    }

    public function now(ProviderConfig $p): CarbonImmutable
    {
        return CarbonImmutable::now($p->timezone ?: Cast::string(config('mail_rotation.timezone', 'UTC')));
    }

    public function bucket(ProviderConfig $p, string $period, ?CarbonImmutable $at = null): string
    {
        $at ??= $this->now($p);

        return match ($period) {
            'hour' => $at->format('YmdH'),
            'month' => $at->format('Ym'),
            default => $at->format('Ymd'),
        };
    }

    public function key(ProviderConfig $p, string $period, ?CarbonImmutable $at = null): string
    {
        return "mailrot:{$p->name}:used:{$period}:".$this->bucket($p, $period, $at);
    }

    public function used(ProviderConfig $p, string $period): int
    {
        return max(0, Cast::int($this->store()->get($this->key($p, $period), 0)));
    }

    /** Hard ceiling for a period after the safety margin (null = unlimited). */
    public function effectiveLimit(ProviderConfig $p, string $period): ?int
    {
        $limit = $p->limits[$period] ?? null;
        if ($limit === null) {
            return null;
        }
        $margin = min(1.0, max(0.0, Cast::float(config('mail_rotation.safety_margin', 0.9))));

        return max(1, (int) floor($limit * $margin));
    }

    /** Ceiling for one message class: critical = all, normal = minus reserve, bulk = bulk share. */
    public function allowedLimit(ProviderConfig $p, string $period, MessagePriority $priority): ?int
    {
        $eff = $this->effectiveLimit($p, $period);
        if ($eff === null || $priority === MessagePriority::Critical) {
            return $eff;
        }
        if ($priority === MessagePriority::Normal) {
            $reserve = min(0.95, max(0.0, Cast::float(config('mail_rotation.reserved.critical', 0.2))));

            return (int) floor($eff * (1 - $reserve));
        }

        $share = min(1.0, max(0.0, Cast::float(config('mail_rotation.bulk.max_usage', 0.5))));

        return (int) floor($eff * $share);
    }

    public function secondsUntilReset(ProviderConfig $p, string $period): int
    {
        $now = $this->now($p);
        $end = match ($period) {
            'hour' => $now->startOfHour()->addHour(),
            'month' => $now->startOfMonth()->addMonth(),
            default => $now->startOfDay()->addDay(),
        };

        return max(1, (int) $now->diffInSeconds($end, true));
    }

    /**
     * Atomically take one unit of every limited period. Returns a Reservation, or a Denial with the
     * blocking periods and the time until the provider has quota again.
     */
    public function reserve(ProviderConfig $p, MessagePriority $priority): Reservation|Denial
    {
        $lock = $this->locks()->lock("mailrot:{$p->name}:lock", 10);
        try {
            $got = $lock->block(Cast::int(config('mail_rotation.lock_wait_seconds', 3)));
        } catch (LockTimeoutException) {
            $got = false;
        }
        if (! $got) {
            return new Denial('lock_busy', 5);
        }

        try {
            $blocking = [];
            foreach (self::PERIODS as $period) {
                $limit = $this->allowedLimit($p, $period, $priority);
                if ($limit !== null && $this->used($p, $period) >= $limit) {
                    $blocking[] = $period;
                }
            }
            if ($blocking !== []) {
                // Usable again only when every blocking period has reset.
                $wait = max(array_map(fn ($period) => $this->secondsUntilReset($p, $period), $blocking));

                return new Denial('quota_'.implode('+', $blocking), $wait);
            }

            $keys = [];
            $at = $this->now($p);
            foreach (self::PERIODS as $period) {
                $key = $this->key($p, $period, $at);
                $this->store()->add($key, 0, $this->secondsUntilReset($p, $period) + 3600);
                $this->store()->increment($key);
                $keys[$period] = $key;
            }

            return new Reservation($p->name, $keys);
        } finally {
            $lock->release();
        }
    }

    /** Give the units back (the provider did not accept the message). */
    public function release(Reservation $r): void
    {
        foreach ($r->keys as $key) {
            if (Cast::int($this->store()->get($key, 0)) > 0) {
                $this->store()->decrement($key);
            }
        }
    }

    /** Highest used/limit ratio over the periods (against the REAL limit, not the margin). */
    public function usageRatio(ProviderConfig $p): float
    {
        $max = 0.0;
        foreach (self::PERIODS as $period) {
            $limit = $p->limits[$period] ?? null;
            if ($limit !== null) {
                $max = max($max, $this->used($p, $period) / $limit);
            }
        }

        return $max;
    }

    /** @return array<string, array{used:int, limit:?int, effective:?int, remaining:?int, resets_in:int}> */
    public function snapshot(ProviderConfig $p): array
    {
        $out = [];
        foreach (self::PERIODS as $period) {
            $eff = $this->effectiveLimit($p, $period);
            $used = $this->used($p, $period);
            $out[$period] = [
                'used' => $used,
                'limit' => $p->limits[$period] ?? null,
                'effective' => $eff,
                'remaining' => $eff === null ? null : max(0, $eff - $used),
                'resets_in' => $this->secondsUntilReset($p, $period),
            ];
        }

        return $out;
    }
}

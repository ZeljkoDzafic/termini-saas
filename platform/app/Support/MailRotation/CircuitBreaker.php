<?php

namespace App\Support\MailRotation;

use Carbon\Carbon;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;

/**
 * Temporary exclusion of a failing provider. Transient errors open the circuit after `threshold`
 * consecutive failures; authentication and quota-type errors open it at once (longer). When the
 * open period ends the provider is tried again ("half open"): the failure counter is kept, so one
 * more failure re-opens it immediately, a success clears it. A manual switch (admin UI) is separate.
 */
class CircuitBreaker
{
    public function __construct(private readonly CacheFactory $cache) {}

    private function store(): Repository
    {
        return $this->cache->store(Cast::nullableString(config('mail_rotation.cache_store')));
    }

    private function k(string $provider, string $what): string
    {
        return "mailrot:{$provider}:{$what}";
    }

    public function openUntil(string $provider): ?int
    {
        $until = Cast::int($this->store()->get($this->k($provider, 'open_until'), 0));

        return $until > Carbon::now()->getTimestamp() ? $until : null;
    }

    public function isManuallyDisabled(string $provider): bool
    {
        return (bool) $this->store()->get($this->k($provider, 'manual_off'), false);
    }

    public function setManuallyDisabled(string $provider, bool $disabled): void
    {
        $disabled
            ? $this->store()->forever($this->k($provider, 'manual_off'), true)
            : $this->store()->forget($this->k($provider, 'manual_off'));
    }

    public function failures(string $provider): int
    {
        return Cast::int($this->store()->get($this->k($provider, 'failures'), 0));
    }

    /** Seconds the provider is excluded for, or null when it can be used. */
    public function retryIn(string $provider): ?int
    {
        $until = $this->openUntil($provider);

        return $until === null ? null : max(1, $until - Carbon::now()->getTimestamp());
    }

    public function recordSuccess(string $provider): void
    {
        $this->store()->forget($this->k($provider, 'failures'));
        $this->store()->forget($this->k($provider, 'open_until'));
        $this->store()->forever($this->k($provider, 'last_success'), Carbon::now()->getTimestamp());
    }

    /** @param 'transient'|'auth'|'quota' $kind */
    public function recordFailure(string $provider, string $kind, ?string $code = null): void
    {
        $window = Cast::int(config('mail_rotation.circuit.failure_window_seconds', 600));
        $this->store()->add($this->k($provider, 'failures'), 0, $window);
        $count = (int) $this->store()->increment($this->k($provider, 'failures'));
        $this->store()->forever($this->k($provider, 'last_error'), ['kind' => $kind, 'code' => $code, 'at' => Carbon::now()->getTimestamp()]);

        $open = match ($kind) {
            'auth' => Cast::int(config('mail_rotation.circuit.auth_open_seconds', 3600)),
            'quota' => Cast::int(config('mail_rotation.circuit.quota_open_seconds', 3600)),
            default => $count >= Cast::int(config('mail_rotation.circuit.threshold', 3))
                ? Cast::int(config('mail_rotation.circuit.open_seconds', 300)) : 0,
        };
        if ($open > 0) {
            $this->store()->put($this->k($provider, 'open_until'), Carbon::now()->getTimestamp() + $open, $open + 60);
        }
    }

    /** @return array{state:string, failures:int, open_until:?int, manual:bool, last_error:?array<string,mixed>, last_success:?int} */
    public function snapshot(string $provider): array
    {
        $manual = $this->isManuallyDisabled($provider);
        $until = $this->openUntil($provider);
        $lastError = $this->store()->get($this->k($provider, 'last_error'));
        $lastSuccess = $this->store()->get($this->k($provider, 'last_success'));

        return [
            'state' => $manual ? 'manual_off' : ($until !== null ? 'open' : 'closed'),
            'failures' => $this->failures($provider),
            'open_until' => $until,
            'manual' => $manual,
            'last_error' => is_array($lastError) ? array_filter($lastError, 'is_string', ARRAY_FILTER_USE_KEY) : null,
            'last_success' => $lastSuccess === null ? null : Cast::int($lastSuccess),
        ];
    }
}

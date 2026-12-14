<?php

namespace App\Support\MailRotation;

/** Read-only view for `mail:rotation:status` and the admin page. Never contains passwords. */
class RotationStatus
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly QuotaStore $quota,
        private readonly CircuitBreaker $breaker,
    ) {}

    /**
     * @return list<array{
     *   name: string, host: string, port: int, encryption: string, username: string, password: string, from_address: string,
     *   limits: array{day:?int, hour:?int, month:?int}, weight: int, priority: int,
     *   sandbox: bool, eligible: bool, ineligible_reason: ?string,
     *   quota: array<string, array{used:int, limit:?int, effective:?int, remaining:?int, resets_in:int}>,
     *   usage_ratio: float, near_limit: bool,
     *   circuit: array{state:string, failures:int, open_until:?int, manual:bool, last_error:?array<string,mixed>, last_success:?int},
     *   state: string
     * }>
     */
    public function providers(): array
    {
        $threshold = Cast::float(config('mail_rotation.alert_threshold', 0.8));
        $rows = [];
        foreach ($this->registry->all() as $p) {
            $reason = $this->registry->ineligibleReason($p);
            $circuit = $this->breaker->snapshot($p->name);
            $ratio = $this->quota->usageRatio($p);
            $rows[] = $p->masked() + [
                'sandbox' => $p->sandbox,
                'eligible' => $reason === null,
                'ineligible_reason' => $reason,
                'quota' => $this->quota->snapshot($p),
                'usage_ratio' => round($ratio, 4),
                'near_limit' => $ratio >= $threshold,
                'circuit' => $circuit,
                'state' => $reason !== null ? $reason : $circuit['state'],
            ];
        }

        return $rows;
    }

    /** @return array{all_near_limit:bool, usable:int, strategy:string, environment:string} */
    public function summary(): array
    {
        $eligible = array_filter($this->providers(), fn ($r) => $r['eligible'] === true && $r['state'] === 'closed');

        return [
            'all_near_limit' => $eligible !== [] && count(array_filter($eligible, fn ($r) => $r['near_limit'] === true)) === count($eligible),
            'usable' => count($eligible),
            'strategy' => Cast::string(config('mail_rotation.strategy', 'priority')),
            'environment' => $this->registry->environment(),
        ];
    }
}

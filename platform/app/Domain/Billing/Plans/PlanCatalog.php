<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\PlanLimit;
use Illuminate\Support\Facades\Config;

/**
 * Cita planove iz config/plans.php (ogranicenja) i spaja ih sa config/pricing.php (cijene i broj
 * osoblja/lokacija kad plan ima `pricing_key`). Konfiguracija se moze predati kroz konstruktor
 * (isti obrazac kao GatewaySelector), pa testovi ne diraju globalni config.
 */
final class PlanCatalog
{
    public const string FREE = 'free';

    /** @var array<array-key, mixed> */
    private readonly array $plans;

    /** @var array<array-key, mixed> */
    private readonly array $pricing;

    /**
     * @param  array<array-key, mixed>|null  $config  sadrzaj config/plans.php
     * @param  array<array-key, mixed>|null  $pricing  sadrzaj config/pricing.php
     */
    public function __construct(private readonly ?array $config = null, ?array $pricing = null)
    {
        $this->plans = $this->arrayAt($this->settings(), 'plans');
        $this->pricing = $pricing ?? self::repositoryArray('pricing');
    }

    /**
     * @return array<string, Plan> redom ranga
     */
    public function all(): array
    {
        $plans = [];

        foreach (array_keys($this->plans) as $code) {
            $plan = $this->find((string) $code);

            if ($plan instanceof Plan) {
                $plans[$plan->code] = $plan;
            }
        }

        uasort($plans, static fn (Plan $a, Plan $b): int => $a->rank <=> $b->rank);

        return $plans;
    }

    public function find(string $code): ?Plan
    {
        $row = $this->plans[$code] ?? null;

        if (! is_array($row)) {
            return null;
        }

        $pricingKey = is_string($row['pricing_key'] ?? null) ? $row['pricing_key'] : null;
        $limits = [];

        foreach (PlanLimit::cases() as $limit) {
            $limits[$limit->value] = $this->resolveLimit($row, $limit, $pricingKey);
        }

        return new Plan(
            code: $code,
            rank: is_int($row['rank'] ?? null) ? $row['rank'] : 0,
            limits: $limits,
            channels: $this->stringList($row, 'channels'),
            features: $this->stringList($row, 'features'),
            pricingKey: $pricingKey,
        );
    }

    /**
     * Najrestriktivniji plan; koristi se kad je pretplata nepoznata, istekla ili otkazana.
     */
    public function free(): Plan
    {
        return $this->find(self::FREE) ?? new Plan(self::FREE, 0, ['staff' => 1, 'locations' => 1, 'appointments_per_month' => 0, 'reminder_messages_per_month' => 0], ['email'], [], null);
    }

    public function unsubscribed(): Plan
    {
        $code = $this->settings()['unsubscribed_plan'] ?? self::FREE;

        return (is_string($code) ? $this->find($code) : null) ?? $this->free();
    }

    public function signupPlanCode(): string
    {
        $code = $this->settings()['signup_plan'] ?? 'start';

        return is_string($code) && $this->find($code) instanceof Plan ? $code : 'start';
    }

    public function trialDays(): int
    {
        $days = $this->settings()['trial_days'] ?? 30;

        return is_int($days) && $days > 0 ? $days : 30;
    }

    public function graceDays(): int
    {
        $days = $this->settings()['past_due_grace_days'] ?? 7;

        return is_int($days) && $days >= 0 ? $days : 7;
    }

    /**
     * Mjesecna cijena plana iz config/pricing.php, ili null kad plan nema cijenu (free) ili valuta
     * nije u cjeniku.
     */
    public function monthlyPrice(Plan $plan, string $currency): ?int
    {
        if ($plan->pricingKey === null) {
            return null;
        }

        $planRow = $this->arrayAt($this->arrayAt($this->pricing, 'plans'), $plan->pricingKey);
        $price = $this->arrayAt($planRow, 'price')[$currency] ?? null;

        return is_int($price) ? $price : null;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function resolveLimit(array $row, PlanLimit $limit, ?string $pricingKey): ?int
    {
        if ($pricingKey !== null && in_array($limit, [PlanLimit::Staff, PlanLimit::Locations], true)) {
            $pricingPlan = $this->arrayAt($this->arrayAt($this->pricing, 'plans'), $pricingKey);
            $value = $this->arrayAt($pricingPlan, 'limits')[$limit === PlanLimit::Staff ? 'staff' : 'locations'] ?? null;

            return is_int($value) ? $value : null;
        }

        $limits = $this->arrayAt($row, 'limits');
        $value = $limits[$limit->value] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return list<string>
     */
    private function stringList(array $row, string $key): array
    {
        $list = $row[$key] ?? null;

        return is_array($list) ? array_values(array_filter($list, is_string(...))) : [];
    }

    /**
     * @param  array<array-key, mixed>  $source
     * @return array<array-key, mixed>
     */
    private function arrayAt(array $source, string $key): array
    {
        $value = $source[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(): array
    {
        return $this->config ?? self::repositoryArray('plans');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function repositoryArray(string $key): array
    {
        /** @var mixed $value */
        $value = Config::get($key, []);

        return is_array($value) ? $value : [];
    }
}

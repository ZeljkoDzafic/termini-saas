<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\InvalidSubscriptionTransitionException;
use App\Domain\Billing\Exceptions\UnknownPlanException;
use App\Domain\Billing\Plans\Plan;
use App\Domain\Billing\Plans\PlanCatalog;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * T1206: `subscriptions.status` CHECK (db/schema.sql sekcija 09). start() uvijek kreira pretplatu
 * u `trialing` statusu (bez current_period — probni period se ne modelira kao tstzrange ovdje jer
 * schema ne propisuje obavezan pocetak/kraj probnog perioda); activate()/cancel() dalje mijenjaju
 * status preko ALLOWED_TRANSITIONS (isti stil kao TreatmentPlanService::ALLOWED_TRANSITIONS).
 *
 * P2-03: startTrial() upisuje probni period u `current_period` (trajanje iz config/plans.php),
 * changePlan()/extendTrial() koristi platformski admin, a expireDueTrials() (scheduler) spusta biznis
 * kojem je probni period istekao na `free` plan. Prava naplata pretplate NE postoji: dok nema
 * konfigurisanog platnog provajdera, placeni plan dodjeljuje iskljucivo platformski admin.
 */
final class SubscriptionService
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_TRANSITIONS = [
        'trialing' => ['active', 'cancelled'],
        'active' => ['past_due', 'cancelled'],
        'past_due' => ['active', 'cancelled'],
        'cancelled' => [],
    ];

    private readonly PlanCatalog $catalog;

    public function __construct(?PlanCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? new PlanCatalog;
    }

    public function start(Organization $organization, string $planCode, int $seats = 1): Subscription
    {
        return RunsInTenant::run($organization->id, static fn (): Subscription => Subscription::create([
            'organization_id' => $organization->id,
            'plan_code' => $planCode,
            'status' => SubscriptionStatus::Trialing,
            'seats' => $seats,
        ]));
    }

    /**
     * Pretplata u probnom periodu: plan iz `signup_plan`, trajanje iz `trial_days`.
     */
    public function startTrial(Organization $organization, ?string $planCode = null, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();
        $planCode ??= $this->catalog->signupPlanCode();
        $this->assertPlanExists($planCode);

        $subscription = $this->start($organization, $planCode);
        $this->persist($subscription, ['current_period' => new TimeRange($now, $now->addDays($this->catalog->trialDays()))]);

        return $subscription;
    }

    /**
     * Platformski admin: promjena plana (npr. nakon dogovora o placanju van sistema).
     */
    public function changePlan(Subscription $subscription, string $planCode): Subscription
    {
        $this->assertPlanExists($planCode);

        $this->persist($subscription, ['plan_code' => $planCode]);

        return $subscription;
    }

    /**
     * Produzenje probnog perioda: samo pretplata koja je jos `trialing`. Racuna se od kraja
     * trenutnog perioda ako nije istekao, inace od sada.
     */
    public function extendTrial(Subscription $subscription, int $days, ?CarbonImmutable $now = null): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Trialing) {
            throw InvalidSubscriptionTransitionException::forStatuses($subscription->status, SubscriptionStatus::Trialing);
        }

        $now ??= CarbonImmutable::now();
        $end = $subscription->current_period?->end;
        $base = $end !== null && $end->greaterThan($now) ? $end : $now;

        $this->persist($subscription, ['current_period' => new TimeRange($subscription->current_period->start ?? $now, $base->addDays(max(1, $days)))]);

        return $subscription;
    }

    public function markPastDue(Subscription $subscription): Subscription
    {
        return $this->transition($subscription, SubscriptionStatus::PastDue);
    }

    /**
     * Probni period je istekao: biznis prelazi na `free` plan (aktivna pretplata bez perioda).
     * Nista se ne brise; podaci ostaju, samo se primjenjuju `free` ogranicenja.
     */
    public function downgradeToFree(Subscription $subscription): Subscription
    {
        $subscription = $this->transition($subscription, SubscriptionStatus::Active);
        $this->persist($subscription, ['plan_code' => PlanCatalog::FREE, 'current_period' => null]);

        return $subscription;
    }

    /**
     * Scheduler (`subscriptions:expire-trials`): spusta sve pretplate ciji je probni period istekao.
     * Pretplate su pod RLS-om (migracija 000306): sistemski tok bez HTTP konteksta cita ih kao platforma, a svaku izmjenu radi u kontekstu njenog biznisa.
     */
    public function expireDueTrials(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $count = 0;

        /** @var Collection<int, Subscription> $due */
        $due = CrossTenantAccess::asPlatformAdmin(static fn () => Subscription::withoutTenantScope()
            ->where('status', SubscriptionStatus::Trialing->value)
            ->whereRaw('upper(current_period) < ?', [$now->utc()->toIso8601String()])
            ->get());

        foreach ($due as $subscription) {
            $this->downgradeToFree($subscription);
            $count++;
        }

        return $count;
    }

    public function activate(Subscription $subscription): Subscription
    {
        return $this->transition($subscription, SubscriptionStatus::Active);
    }

    public function cancel(Subscription $subscription): Subscription
    {
        return $this->transition($subscription, SubscriptionStatus::Cancelled);
    }

    private function assertPlanExists(string $planCode): void
    {
        if (! $this->catalog->find($planCode) instanceof Plan) {
            throw UnknownPlanException::forCode($planCode);
        }
    }

    private function transition(Subscription $subscription, SubscriptionStatus $newStatus): Subscription
    {
        $allowed = self::ALLOWED_TRANSITIONS[$subscription->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw InvalidSubscriptionTransitionException::forStatuses($subscription->status, $newStatus);
        }

        $subscription->status = $newStatus;
        RunsInTenant::run($subscription->organization_id, static fn (): bool => $subscription->save());

        return $subscription;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persist(Subscription $subscription, array $attributes): void
    {
        RunsInTenant::run($subscription->organization_id, static fn (): bool => $subscription->forceFill($attributes)->save());
    }
}

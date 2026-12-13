<?php

declare(strict_types=1);

namespace App\Domain\Billing\Plans;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\NotificationLog;
use App\Models\ProviderEngagement;
use App\Models\Subscription;
use App\Support\Tenancy\RunsInTenant;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jedino mjesto koje odlucuje sta biznis smije prema svom planu (P2-03): koji je plan stvarno
 * na snazi, koliko je potroseno i da li se jos smije dodati clan tima / lokacija / termin /
 * poruka ili koristiti funkcija. Sve odluke su FAIL-CLOSED: nepoznat plan, istekao probni period,
 * otkazana pretplata i biznis bez pretplate dobijaju `free` ogranicenja (vidi PlanCatalog).
 *
 * Mjesec za mjesecne limite je kalendarski mjesec u vremenskoj zoni `plans.billing_timezone`.
 */
final class EntitlementService
{
    /** @var list<NotificationChannel> kanali koji se mjere i ogranicavaju planom (e-mail nije) */
    private const array METERED_CHANNELS = [
        NotificationChannel::Sms,
        NotificationChannel::Whatsapp,
        NotificationChannel::Viber,
        NotificationChannel::Telegram,
    ];

    public function __construct(
        private readonly PlanCatalog $catalog,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function catalog(): PlanCatalog
    {
        return $this->catalog;
    }

    public function state(string $organizationId, ?CarbonImmutable $now = null): EntitlementState
    {
        $now ??= CarbonImmutable::now();
        // `subscriptions` je pod RLS-om: citanje ide u kontekstu TE organizacije (poziva se i iz javnih tokova i panela drugog biznisa).
        $subscription = RunsInTenant::run($organizationId, static fn (): ?Subscription => Subscription::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->orderByDesc('created_at')
            ->first());

        if (! $subscription instanceof Subscription) {
            return new EntitlementState($this->catalog->unsubscribed(), 'none', null, null, null);
        }

        $plan = $this->catalog->find($subscription->plan_code);
        $end = $subscription->current_period?->end;
        $free = $this->catalog->free();

        if (! $plan instanceof Plan) {
            return new EntitlementState($free, 'unknown_plan', $subscription, $end, $subscription->plan_code);
        }

        $grace = $this->catalog->graceDays();
        $code = $subscription->plan_code;

        return match ($subscription->status) {
            SubscriptionStatus::Trialing => $end !== null && $end->lessThan($now)
                ? new EntitlementState($free, 'trial_expired', $subscription, $end, $code)
                : new EntitlementState($plan, 'trial', $subscription, $end, $code),
            SubscriptionStatus::Active => $end !== null && $end->addDays($grace)->lessThan($now)
                ? new EntitlementState($free, 'lapsed', $subscription, $end, $code)
                : new EntitlementState($plan, 'active', $subscription, $end, $code),
            // Nepoznat trenutak dospijeca (bez kraja perioda) se ne tumaci povoljno.
            SubscriptionStatus::PastDue => $end !== null && $end->addDays($grace)->greaterThanOrEqualTo($now)
                ? new EntitlementState($plan, 'past_due', $subscription, $end, $code)
                : new EntitlementState($free, 'lapsed', $subscription, $end, $code),
            // Otkazana pretplata gubi placeni plan odmah (fail-closed); podaci ostaju.
            SubscriptionStatus::Cancelled => new EntitlementState($free, 'cancelled', $subscription, $end, $code),
        };
    }

    public function plan(string $organizationId, ?CarbonImmutable $now = null): Plan
    {
        return $this->state($organizationId, $now)->plan;
    }

    public function hasFeature(string $organizationId, PlanFeature $feature): bool
    {
        return $this->plan($organizationId)->hasFeature($feature);
    }

    /**
     * @throws FeatureNotInPlanException
     */
    public function assertFeature(string $organizationId, PlanFeature $feature): void
    {
        $plan = $this->plan($organizationId);

        if (! $plan->hasFeature($feature)) {
            throw new FeatureNotInPlanException($feature, $plan->code);
        }
    }

    public function canAdd(string $organizationId, PlanLimit $limit, ?CarbonImmutable $at = null): bool
    {
        $max = $this->plan($organizationId)->limit($limit);

        return $max === null || $this->usage($organizationId, $limit, $at) < $max;
    }

    /**
     * @throws PlanLimitExceededException
     */
    public function assertCanAdd(string $organizationId, PlanLimit $limit, ?CarbonImmutable $at = null): void
    {
        $plan = $this->plan($organizationId);
        $max = $plan->limit($limit);

        if ($max !== null && $this->usage($organizationId, $limit, $at) >= $max) {
            throw new PlanLimitExceededException($limit, $max, $plan->code);
        }
    }

    /**
     * Da li smije poslati podsjetnik tim kanalom: kanal mora biti u planu, a poruke preko
     * SMS/OTT kanala moraju stati u mjesecnu kvotu. E-mail nije ogranicen.
     */
    public function allowsReminder(string $organizationId, NotificationChannel $channel, ?CarbonImmutable $now = null): bool
    {
        if (! in_array($channel, self::METERED_CHANNELS, true)) {
            return true;
        }

        $plan = $this->plan($organizationId, $now);

        if (! $plan->allowsChannel($channel)) {
            return false;
        }

        $max = $plan->limit(PlanLimit::ReminderMessagesPerMonth);

        return $max === null || $this->usage($organizationId, PlanLimit::ReminderMessagesPerMonth, $now) < $max;
    }

    /**
     * Potrosnja za limit. Mjesecni limiti se racunaju za mjesec koji sadrzi `$at` (podrazumijevano
     * tekuci).
     */
    public function usage(string $organizationId, PlanLimit $limit, ?CarbonImmutable $at = null): int
    {
        $at ??= CarbonImmutable::now();

        return match ($limit) {
            PlanLimit::Staff => $this->activeStaff($organizationId),
            PlanLimit::Locations => RunsInTenant::run($organizationId, static fn (): int => Location::withoutTenantScope()->where('organization_id', $organizationId)->count()),
            PlanLimit::AppointmentsPerMonth => $this->appointmentsInMonth($organizationId, $at),
            PlanLimit::ReminderMessagesPerMonth => $this->messagesInMonth($organizationId, $at),
        };
    }

    /**
     * Pruzalac vec ima neistekao angazman u biznisu, pa novi angazman (druga lokacija) ne povecava
     * broj clanova tima.
     */
    public function providerIsCounted(string $organizationId, string $providerId): bool
    {
        // `provider_engagements` je pod RLS-om: provjera ide u kontekstu biznisa.
        return RunsInTenant::run($organizationId, static fn (): bool => ProviderEngagement::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->where('provider_id', $providerId)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', CarbonImmutable::now()->toDateString()))
            ->exists());
    }

    /**
     * Clanovi tima = razliciti pruzaoci sa neistekom angazmanom (drugi angazman istog pruzaoca na
     * drugoj lokaciji ne povecava broj).
     */
    private function activeStaff(string $organizationId): int
    {
        return RunsInTenant::run($organizationId, static fn (): int => ProviderEngagement::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', CarbonImmutable::now()->toDateString()))
            ->distinct()
            ->count('provider_id'));
    }

    private function appointmentsInMonth(string $organizationId, CarbonImmutable $at): int
    {
        [$from, $to] = $this->monthBounds($at);

        // `appointments` je pod RLS: brojanje mora ici u tenant kontekstu TE organizacije, inace
        // bi bez postavljene sesijske varijable vratilo 0 i limit bi se tiho zaobisao.
        return $this->tenant->runFor($organizationId, function () use ($organizationId, $from, $to): int {
            return DB::transaction(function () use ($organizationId, $from, $to): int {
                $this->variable->set($organizationId);

                return Appointment::query()
                    ->where('organization_id', $organizationId)
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->whereRaw('lower(slot) >= ? AND lower(slot) < ?', [$from->utc()->toIso8601String(), $to->utc()->toIso8601String()])
                    ->count();
            });
        });
    }

    private function messagesInMonth(string $organizationId, CarbonImmutable $at): int
    {
        [$from, $to] = $this->monthBounds($at);

        // `notification_log` je pod RLS-om: brojanje ide u kontekstu TE organizacije (bez njega bi vratilo 0 i limit bi se tiho zaobisao).
        return RunsInTenant::run($organizationId, static fn (): int => NotificationLog::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->whereIn('channel', array_map(static fn (NotificationChannel $c): string => $c->value, self::METERED_CHANNELS))
            ->where('status', 'sent')
            ->where('created_at', '>=', $from->utc()->toIso8601String())
            ->where('created_at', '<', $to->utc()->toIso8601String())
            ->count());
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function monthBounds(CarbonImmutable $at): array
    {
        $timezone = config('plans.billing_timezone', 'Europe/Sarajevo');
        $start = $at->setTimezone(is_string($timezone) ? $timezone : 'Europe/Sarajevo')->startOfMonth();

        return [$start, $start->addMonthNoOverflow()];
    }
}

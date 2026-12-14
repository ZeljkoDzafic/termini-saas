<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\InvalidSubscriptionTransitionException;
use App\Domain\Billing\Exceptions\UnknownPlanException;
use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Billing\Plans\PlanCatalog;
use App\Domain\Billing\Plans\PlanLimitExceededException;
use App\Domain\Billing\SubscriptionService;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Subscription;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * P2-03: planovi, probni period i ogranicenja. Test okruzenje podrazumijevano daje biznisu bez
 * pretplate `business` (phpunit.xml); ovdje se to prebacuje na produkcijski fail-closed `free`.
 */
final class PlanEntitlementTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['plans.unsubscribed_plan' => 'free']);
    }

    public function test_catalog_takes_staff_and_location_limits_from_pricing_config(): void
    {
        $catalog = app(PlanCatalog::class);

        $this->assertSame(1, $catalog->find('free')?->limit(PlanLimit::Staff));
        $this->assertSame(config('pricing.plans.start.limits.staff'), $catalog->find('start')?->limit(PlanLimit::Staff));
        $this->assertSame(config('pricing.plans.pro.limits.staff'), $catalog->find('pro')?->limit(PlanLimit::Staff));
        $this->assertNull($catalog->find('business')?->limit(PlanLimit::Staff), 'business u pricing.php nema ogranicenja');
        $this->assertNull($catalog->find('nepostojeci'));
        $this->assertSame(['free', 'start', 'pro', 'business'], array_keys($catalog->all()));
        $this->assertSame(25, $catalog->monthlyPrice($catalog->find('start') ?? $catalog->free(), 'BAM'));
        $this->assertNull($catalog->monthlyPrice($catalog->free(), 'BAM'));
    }

    public function test_organization_without_subscription_is_on_free_plan(): void
    {
        $organization = $this->makeOrganization();
        $state = app(EntitlementService::class)->state($organization->id);

        $this->assertSame('none', $state->status);
        $this->assertSame('free', $state->plan->code);
    }

    public function test_trial_keeps_plan_until_it_ends_then_falls_back_to_free(): void
    {
        $organization = $this->makeOrganization();
        $subscription = app(SubscriptionService::class)->startTrial($organization, 'pro');
        $entitlements = app(EntitlementService::class);

        $state = $entitlements->state($organization->id);
        $this->assertSame('trial', $state->status);
        $this->assertSame('pro', $state->plan->code);
        $this->assertSame(30, $state->trialDaysLeft());

        $later = CarbonImmutable::now()->addDays(31);
        $expired = $entitlements->state($organization->id, $later);
        $this->assertSame('trial_expired', $expired->status);
        $this->assertSame('free', $expired->plan->code);
        $this->assertTrue($expired->isDegraded());
        $this->assertSame($subscription->id, $expired->subscription?->id);
    }

    public function test_unknown_plan_cancelled_and_lapsed_subscriptions_fail_closed(): void
    {
        $unknown = $this->makeOrganization();
        Subscription::create(['organization_id' => $unknown->id, 'plan_code' => 'basic']);
        $this->assertSame('free', app(EntitlementService::class)->plan($unknown->id)->code);

        $cancelled = $this->makeOrganization();
        $sub = app(SubscriptionService::class)->startTrial($cancelled, 'pro');
        app(SubscriptionService::class)->cancel($sub);
        $this->assertSame('free', app(EntitlementService::class)->plan($cancelled->id)->code);

        $lapsed = $this->makeOrganization();
        $sub = Subscription::create([
            'organization_id' => $lapsed->id,
            'plan_code' => 'pro',
            'status' => SubscriptionStatus::PastDue,
            'current_period' => new TimeRange(CarbonImmutable::now()->subDays(40), CarbonImmutable::now()->subDays(10)),
        ]);
        $this->assertSame('lapsed', app(EntitlementService::class)->state($lapsed->id)->status);
        $this->assertSame('free', app(EntitlementService::class)->plan($lapsed->id)->code);

        // U roku odgode plan jos vazi.
        $sub->forceFill(['current_period' => new TimeRange(CarbonImmutable::now()->subDays(30), CarbonImmutable::now()->subDays(2))])->save();
        $this->assertSame('past_due', app(EntitlementService::class)->state($lapsed->id)->status);
        $this->assertSame('pro', app(EntitlementService::class)->plan($lapsed->id)->code);
    }

    public function test_staff_limit_counts_distinct_providers_and_blocks_the_next_one(): void
    {
        $organization = $this->makeOrganization();
        app(SubscriptionService::class)->startTrial($organization, 'free');
        $locationA = $this->makeLocation($organization);
        $first = $this->makeProvider();
        $this->makeEngagement($first, $organization, $locationA);

        // Isti pruzalac, druga lokacija: nije novi clan tima (a lokacija je prekoracenje Free plana).
        $this->assertSame(1, app(EntitlementService::class)->usage($organization->id, PlanLimit::Staff));

        try {
            $this->makeEngagement($this->makeProvider(), $organization, $locationA);
            $this->fail('Drugi clan tima na Free planu mora biti odbijen.');
        } catch (PlanLimitExceededException $e) {
            $this->assertSame(PlanLimit::Staff, $e->limit);
            $this->assertSame(1, $e->max);
            $this->assertStringContainsString('1', $e->getMessage());
        }

        $this->assertSame(1, app(EntitlementService::class)->usage($organization->id, PlanLimit::Staff), 'odbijen angazman nije upisan');
    }

    public function test_upgrade_raises_the_staff_limit(): void
    {
        $organization = $this->makeOrganization();
        $subscription = app(SubscriptionService::class)->startTrial($organization, 'free');
        $location = $this->makeLocation($organization);
        $this->makeEngagement($this->makeProvider(), $organization, $location);

        app(SubscriptionService::class)->changePlan($subscription, 'start');
        $this->makeEngagement($this->makeProvider(), $organization, $location);

        $this->expectException(PlanLimitExceededException::class);
        $this->makeEngagement($this->makeProvider(), $organization, $location);
    }

    public function test_location_limit_blocks_extra_locations(): void
    {
        $organization = $this->makeOrganization();
        app(SubscriptionService::class)->startTrial($organization, 'start');
        $this->makeLocation($organization);

        $this->expectException(PlanLimitExceededException::class);
        $this->makeLocation($organization);
    }

    public function test_monthly_appointment_limit_counts_only_the_own_organization_and_ignores_cancelled(): void
    {
        config(['plans.plans.free.limits.appointments_per_month' => 2]);
        $organization = $this->makeOrganization();
        $other = $this->makeOrganization();
        app(SubscriptionService::class)->startTrial($organization, 'free');
        $location = $this->makeLocation($organization);
        $otherLocation = $this->makeLocation($other);
        $start = CarbonImmutable::now()->addMonth()->startOfMonth()->addDays(3)->setTime(10, 0);

        $this->makeAppointment($organization->id, $location->id, $start);
        $cancelled = $this->makeAppointment($organization->id, $location->id, $start->addHour());
        // Tudji termini ne troše kvotu ovog biznisa.
        $this->makeAppointment($other->id, $otherLocation->id, $start);
        $this->makeAppointment($other->id, $otherLocation->id, $start->addHour());

        $entitlements = app(EntitlementService::class);
        $this->assertSame(2, $entitlements->usage($organization->id, PlanLimit::AppointmentsPerMonth, $start));

        $cancelled->forceFill(['status' => AppointmentStatus::Cancelled])->save();
        $this->assertSame(1, $entitlements->usage($organization->id, PlanLimit::AppointmentsPerMonth, $start));

        $this->makeAppointment($organization->id, $location->id, $start->addHours(2));

        try {
            $this->makeAppointment($organization->id, $location->id, $start->addHours(3));
            $this->fail('Treci termin u mjesecu mora biti odbijen.');
        } catch (PlanLimitExceededException $e) {
            $this->assertSame(PlanLimit::AppointmentsPerMonth, $e->limit);
        }

        // Drugi mjesec ima svoju kvotu.
        $nextMonth = $this->makeAppointment($organization->id, $location->id, $start->addMonth());
        $this->assertSame(AppointmentStatus::Confirmed, $nextMonth->status);
    }

    public function test_features_are_gated_by_plan(): void
    {
        $organization = $this->makeOrganization();
        $subscription = app(SubscriptionService::class)->startTrial($organization, 'start');
        $entitlements = app(EntitlementService::class);

        $this->assertFalse($entitlements->hasFeature($organization->id, PlanFeature::Deposits));

        try {
            $entitlements->assertFeature($organization->id, PlanFeature::Deposits);
            $this->fail('Start plan ne otkljucava depozit.');
        } catch (FeatureNotInPlanException $e) {
            $this->assertSame(PlanFeature::Deposits, $e->feature);
        }

        app(SubscriptionService::class)->changePlan($subscription, 'pro');
        $entitlements->assertFeature($organization->id, PlanFeature::Deposits);
        $this->assertTrue($entitlements->hasFeature($organization->id, PlanFeature::Packages));
    }

    public function test_reminder_channels_and_monthly_message_quota(): void
    {
        config(['plans.plans.start.limits.reminder_messages_per_month' => 1]);
        $organization = $this->makeOrganization();
        app(SubscriptionService::class)->startTrial($organization, 'start');
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->allowsReminder($organization->id, NotificationChannel::Email), 'e-mail nije ogranicen');
        $this->assertFalse($entitlements->allowsReminder($organization->id, NotificationChannel::Sms), 'SMS nije u Start planu');
        $this->assertTrue($entitlements->allowsReminder($organization->id, NotificationChannel::Viber));

        NotificationLog::create([
            'organization_id' => $organization->id,
            'channel' => NotificationChannel::Viber,
            'template_key' => 'appointment_reminder_24h',
            'status' => 'sent',
        ]);

        $this->assertFalse($entitlements->allowsReminder($organization->id, NotificationChannel::Viber), 'kvota poruka je potrosena');
        $this->assertTrue($entitlements->allowsReminder($organization->id, NotificationChannel::Email));
    }

    public function test_subscription_service_trial_lifecycle(): void
    {
        $organization = $this->makeOrganization();
        $service = app(SubscriptionService::class);
        $subscription = $service->startTrial($organization);

        $this->assertSame('start', $subscription->plan_code);
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame(30, $this->periodDays($subscription));

        $extended = $service->extendTrial($subscription, 14);
        $this->assertSame(44, $this->periodDays($extended));

        $this->expectException(UnknownPlanException::class);
        $service->changePlan($subscription, 'platinum');
    }

    public function test_extend_trial_rejects_non_trialing_subscription(): void
    {
        $organization = $this->makeOrganization();
        $service = app(SubscriptionService::class);
        $subscription = $service->activate($service->startTrial($organization));

        $this->expectException(InvalidSubscriptionTransitionException::class);
        $service->extendTrial($subscription, 7);
    }

    public function test_expire_command_downgrades_only_ended_trials_to_free(): void
    {
        $ended = $this->makeOrganization();
        $running = $this->makeOrganization();
        $service = app(SubscriptionService::class);
        $endedSub = $service->startTrial($ended, 'pro', CarbonImmutable::now()->subDays(40));
        $runningSub = $service->startTrial($running, 'pro');

        $this->artisanCommand('subscriptions:expire-trials')->assertExitCode(0);

        $endedSub->refresh();
        $this->assertSame('free', $endedSub->plan_code);
        $this->assertSame(SubscriptionStatus::Active, $endedSub->status);
        $this->assertNull($endedSub->current_period);
        $this->assertSame('pro', $runningSub->refresh()->plan_code);
        $this->assertSame(SubscriptionStatus::Trialing, $runningSub->status);

        // Idempotentno.
        $this->assertSame(0, $service->expireDueTrials());
    }

    public function test_subscription_changes_are_audited(): void
    {
        $organization = $this->makeOrganization();
        $service = app(SubscriptionService::class);
        $audit = app(AuditLogger::class);
        $audit->flush();

        $service->changePlan($service->startTrial($organization), 'pro');

        $this->assertGreaterThanOrEqual(2, $audit->pendingCount(), 'subscription.created i subscription.updated');
    }

    private function periodDays(Subscription $subscription): int
    {
        $period = $subscription->current_period;
        $this->assertNotNull($period?->start);
        $this->assertNotNull($period->end);

        return (int) round($period->start->diffInDays($period->end));
    }

    private function makeAppointment(string $organizationId, string $locationId, CarbonImmutable $start): Appointment
    {
        return app(TenantContext::class)->runFor($organizationId, fn (): Appointment => Appointment::create([
            'organization_id' => $organizationId,
            'location_id' => $locationId,
            'slot' => new TimeRange($start, $start->addMinutes(30)),
            'status' => AppointmentStatus::Confirmed,
        ]));
    }
}

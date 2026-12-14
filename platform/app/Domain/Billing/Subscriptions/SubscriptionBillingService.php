<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Domain\Billing\Plans\PlanCatalog;
use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Naplata pretplate (spec 004 X23). Pravila:
 *  - plan se mijenja SAMO iz potvrdjenog (potpisanog) webhooka, nikad na povratku browsera;
 *  - svaki webhook se obradjuje najvise jednom (`subscription_events` UNIQUE provider + event id), pa
 *    ponovljen isporuka provajdera nije drugi efekat;
 *  - dogadjaj za plan koji ne postoji ili za nepoznatu organizaciju se biljezi i ignorise.
 */
final class SubscriptionBillingService
{
    public function __construct(
        private readonly SubscriptionGatewaySelector $gateways,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
    ) {}

    public function available(): bool
    {
        return $this->gateways->enabled() !== null;
    }

    /**
     * @throws SubscriptionBillingException
     */
    public function startCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $gateway = $this->gateways->enabled() ?? throw SubscriptionBillingException::because('disabled');
        $plan = (new PlanCatalog)->find($planCode);

        if ($plan === null || $plan->pricingKey === null) {
            throw SubscriptionBillingException::because('unknown_plan');
        }

        return $gateway->createCheckout($organization, $planCode, $successUrl, $cancelUrl);
    }

    /**
     * @return string ishod: applied | duplicate | ignored
     */
    public function handle(SubscriptionEvent $event): string
    {
        // Webhook nema kontekst biznisa (referenca pretplate nema organization_id), a `subscriptions` je pod RLS-om: obrada ide kao platforma.
        $this->drainAnnouncements();
        $outcome = CrossTenantAccess::asPlatformAdmin(fn (): string => $this->process($event));

        // 'payment.confirmed' se objavljuje tek nakon sto je transakcija obrade zavrsena.
        $payments = app(SubscriptionPaymentService::class);

        foreach ($this->drainAnnouncements() as $payment) {
            $payments->announce($payment, null);
        }

        return $outcome;
    }

    /** @var list<SubscriptionPayment> */
    private array $announcements = [];

    /**
     * @return list<SubscriptionPayment>
     */
    private function drainAnnouncements(): array
    {
        $drained = $this->announcements;
        $this->announcements = [];

        return $drained;
    }

    private function process(SubscriptionEvent $event): string
    {
        return DB::transaction(function () use ($event): string {
            // ON CONFLICT DO NOTHING (ne hvatanje izuzetka): kvar unique indeksa bi inace prekinuo transakciju.
            $inserted = DB::table('subscription_events')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'provider' => $event->provider,
                'provider_event_id' => $event->eventId,
                'type' => $event->type,
                'outcome' => 'received',
            ]);

            if ($inserted === 0) {
                return 'duplicate';
            }

            $subscription = $this->resolve($event);
            $outcome = $subscription instanceof Subscription ? $this->apply($subscription, $event) : 'ignored';

            DB::table('subscription_events')
                ->where('provider', $event->provider)->where('provider_event_id', $event->eventId)
                ->update(['outcome' => $outcome, 'subscription_id' => $subscription?->id]);

            return $outcome;
        });
    }

    private function resolve(SubscriptionEvent $event): ?Subscription
    {
        if ($event->providerReference !== null) {
            $found = Subscription::withoutTenantScope()->where('provider', $event->provider)->where('provider_reference', $event->providerReference)->first();

            if ($found instanceof Subscription) {
                return $found;
            }
        }

        if ($event->type === SubscriptionEvent::ACTIVATED && $event->organizationId !== null) {
            return Subscription::withoutTenantScope()->where('organization_id', $event->organizationId)->orderByDesc('created_at')->first();
        }

        return null;
    }

    private function apply(Subscription $subscription, SubscriptionEvent $event): string
    {
        switch ($event->type) {
            case SubscriptionEvent::ACTIVATED:
                $plan = $event->planCode !== null ? (new PlanCatalog)->find($event->planCode) : null;

                if ($plan === null || $plan->pricingKey === null) {
                    return 'ignored';
                }

                $subscription->forceFill([
                    'plan_code' => $plan->code,
                    'status' => SubscriptionStatus::Active,
                    'current_period' => null,
                    'provider' => $event->provider,
                    'provider_reference' => $event->providerReference,
                ])->save();
                $this->record($subscription, 'subscription.activated', ['plan' => $plan->code, 'provider' => $event->provider]);

                // Rucna potvrda upisuje i objavljuje uplatu sama (SubscriptionPaymentService::confirmManually).
                if ($event->provider !== 'manual') {
                    $this->announcements[] = app(SubscriptionPaymentService::class)->recordProviderPayment($event, $subscription->organization_id, $plan->code);
                }

                return 'applied';
            case SubscriptionEvent::RENEWED:
                if ($subscription->status === SubscriptionStatus::PastDue) {
                    $subscription->forceFill(['status' => SubscriptionStatus::Active])->save();
                    $this->record($subscription, 'subscription.recovered', ['provider' => $event->provider]);
                    $this->announcements[] = app(SubscriptionPaymentService::class)->recordProviderPayment($event, $subscription->organization_id, $subscription->plan_code);

                    return 'applied';
                }

                return 'ignored';
            case SubscriptionEvent::PAYMENT_FAILED:
                if ($subscription->status === SubscriptionStatus::Active) {
                    $this->subscriptions->markPastDue($subscription);
                    $this->record($subscription, 'subscription.payment_failed', ['provider' => $event->provider]);

                    return 'applied';
                }

                return 'ignored';
            case SubscriptionEvent::CANCELLED:
                if ($subscription->status !== SubscriptionStatus::Cancelled && $subscription->plan_code !== PlanCatalog::FREE) {
                    // Pretplata se zavrsava, podaci ostaju: `free` ogranicenja (isto kao istek probnog perioda).
                    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'plan_code' => PlanCatalog::FREE, 'current_period' => null, 'provider_reference' => null])->save();
                    $this->record($subscription, 'subscription.cancelled', ['provider' => $event->provider]);

                    return 'applied';
                }

                return 'ignored';
        }

        return 'ignored';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(Subscription $subscription, string $action, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'subscriptions',
            resourceId: $subscription->id,
            patientIdentityId: null,
            purpose: 'billing',
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: null,
            actingOrganizationId: $subscription->organization_id,
        ));
    }
}

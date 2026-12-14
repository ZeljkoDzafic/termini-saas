<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Domain\Billing\Event\PaymentConfirmed;
use App\Domain\Billing\Plans\PlanCatalog;
use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Jedino mjesto koje mijenja stanje `subscription_payments` (docs/PAYMENTS.md). Rucni nalog: biznis izda nalog (`openManualOrder`),
 * uplati, platform admin potvrdi (`confirmManually`); tek tada se pretplata aktivira, kroz isti put kao potpisan webhook
 * (SubscriptionBillingService::handle, idempotentno po `subscription_events`). Uplate koje potvrdi provajder upisuje `recordProviderPayment`.
 */
final class SubscriptionPaymentService
{
    public function __construct(
        private readonly SubscriptionBillingService $billing,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Iznos naloga u minor jedinicama: env PAYMENTS_SUBSCRIPTION_AMOUNT_<PLAN>_MINOR, inace mjesecna cijena iz config/pricing.php.
     * Nista se ne izmislja: bez izvora cijene baca 'price_not_configured'.
     *
     * @return array{0: int, 1: string}
     *
     * @throws SubscriptionBillingException
     */
    public function amountFor(string $planCode): array
    {
        $plan = (new PlanCatalog)->find($planCode);

        if ($plan === null || $plan->pricingKey === null) {
            throw SubscriptionBillingException::because('unknown_plan');
        }

        $configuredCurrency = config('subscription_billing.amount.currency');
        $currency = is_string($configuredCurrency) && $configuredCurrency !== '' ? strtoupper($configuredCurrency) : 'BAM';
        $override = config('subscription_billing.amount.'.$plan->code.'_minor');

        if (is_numeric($override) && (int) $override > 0) {
            return [(int) $override, $currency];
        }

        $price = (new PlanCatalog)->monthlyPrice($plan, $currency);

        if ($price === null || $price <= 0) {
            throw SubscriptionBillingException::because('price_not_configured');
        }

        return [$price * 100, $currency];
    }

    /**
     * Izdaje (ili vraca postojeci) otvoren rucni nalog za biznis. Radi u kontekstu biznisa (RLS) bez obzira na pozivaoca.
     *
     * @throws SubscriptionBillingException
     */
    public function openManualOrder(Organization $organization, string $planCode): SubscriptionPayment
    {
        [$minor, $currency] = $this->amountFor($planCode);
        $dueDays = config('subscription_billing.manual.due_days');

        return RunsInTenant::run($organization->id, function () use ($organization, $planCode, $minor, $currency, $dueDays): SubscriptionPayment {
            $open = SubscriptionPayment::query()
                ->where('organization_id', $organization->id)
                ->where('driver', 'manual')
                ->where('status', SubscriptionPayment::PENDING)
                ->lockForUpdate()
                ->first();

            if ($open instanceof SubscriptionPayment) {
                if ($open->plan_code === $planCode && $open->amount_minor === $minor && $open->currency === $currency) {
                    return $open;
                }

                $open->forceFill(['status' => SubscriptionPayment::CANCELLED])->save();
            }

            return SubscriptionPayment::create([
                'organization_id' => $organization->id,
                'plan_code' => $planCode,
                'driver' => 'manual',
                'status' => SubscriptionPayment::PENDING,
                'amount_minor' => $minor,
                'currency' => $currency,
                'reference_number' => $this->newReference(),
                'due_on' => CarbonImmutable::now()->addDays(is_int($dueDays) && $dueDays > 0 ? $dueDays : 7)->toDateString(),
            ]);
        });
    }

    /**
     * Platform admin potvrdjuje da je uplata stigla. Obavezna napomena (npr. izvod banke); trag u audit_logu.
     *
     * @throws InvalidArgumentException kad uplata nije otvoren rucni nalog ili nema napomene
     */
    public function confirmManually(SubscriptionPayment $payment, User $admin, string $note): SubscriptionPayment
    {
        if (! $admin->is_platform_admin) {
            throw new InvalidArgumentException('Samo platformski admin potvrdjuje uplatu.');
        }

        $note = trim($note);

        if ($note === '') {
            throw new InvalidArgumentException('Napomena je obavezna.');
        }

        /** @var SubscriptionPayment $confirmed */
        $confirmed = CrossTenantAccess::asPlatformAdmin(function () use ($payment, $admin, $note): SubscriptionPayment {
            $locked = SubscriptionPayment::withoutTenantScope()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->driver !== 'manual' || $locked->status !== SubscriptionPayment::PENDING) {
                throw new InvalidArgumentException('Uplata nije otvoren rucni nalog.');
            }

            $locked->forceFill([
                'status' => SubscriptionPayment::PAID,
                'paid_at' => CarbonImmutable::now(),
                'confirmed_by_user_id' => $admin->id,
                'confirmation_note' => $note,
                'updated_at' => CarbonImmutable::now(),
            ])->save();

            $outcome = $this->billing->handle(new SubscriptionEvent(
                'manual',
                $locked->id,
                SubscriptionEvent::ACTIVATED,
                $locked->organization_id,
                $locked->plan_code,
                $locked->reference_number,
            ));

            if ($outcome === 'ignored') {
                // Plan vise ne postoji ili pretplata ne postoji: nista se ne potvrdjuje.
                throw new InvalidArgumentException('Pretplata se ne moze aktivirati za ovaj nalog.');
            }

            $this->audit->record(new AuditEvent(
                action: 'subscription_payment.confirm_manual',
                resourceType: 'subscription_payments',
                resourceId: $locked->id,
                patientIdentityId: null,
                purpose: 'billing',
                consentGrantId: null,
                result: 'success',
                context: ['driver' => 'manual', 'plan' => $locked->plan_code],
                actorUserId: $admin->id,
                actingOrganizationId: $locked->organization_id,
            ));

            return $locked;
        });

        // Objava tek nakon sto je transakcija zavrsena: slusaoci ne vide nepotvrdjeno stanje.
        $this->announce($confirmed, $admin->id);

        return $confirmed;
    }

    /**
     * Upis uplate koju je potvrdio provajder (potpisan webhook). Poziva se iz SubscriptionBillingService NAKON sto je dogadjaj primijenjen
     * (vec idempotentno po subscription_events); objavu radi pozivalac izvan transakcije. Iznos nije poznat iz dogadjaja pretplate, pa je NULL.
     */
    public function recordProviderPayment(SubscriptionEvent $event, string $organizationId, string $planCode): SubscriptionPayment
    {
        $payment = SubscriptionPayment::withoutTenantScope()->create([
            'organization_id' => $organizationId,
            'plan_code' => $planCode,
            'driver' => in_array($event->provider, ['stripe', 'monri', 'fake'], true) ? $event->provider : 'fake',
            'status' => SubscriptionPayment::PAID,
            'reference_number' => 'ext-'.substr(hash('sha256', $event->provider.':'.$event->eventId), 0, 20),
            'provider_reference' => $event->providerReference,
            'paid_at' => CarbonImmutable::now(),
        ]);

        return $payment;
    }

    /** Objavljuje 'payment.confirmed'; poziva se IZVAN transakcije koja je uplatu potvrdila. */
    public function announce(SubscriptionPayment $payment, ?string $confirmedBy): void
    {
        event(new PaymentConfirmed(
            $payment->id,
            $payment->organization_id,
            $payment->driver,
            $payment->amount_minor,
            $payment->currency,
            $payment->reference_number,
            $confirmedBy,
        ));
    }

    private function newReference(): string
    {
        do {
            $reference = (string) random_int(1_000_000_000, 9_999_999_999);
        } while (SubscriptionPayment::withoutTenantScope()->where('reference_number', $reference)->exists());

        return $reference;
    }
}

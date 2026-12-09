<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Billing\Deposits\DepositService;
use App\Events\PaymentCompleted;
use App\Models\Payment;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;

/**
 * Potvrdjena online uplata racuna depozita potvrdjuje termin (T-10). Callback provajdera je
 * neautentikovan zahtjev bez tenant konteksta, pa se RLS promjenljiva postavlja ovdje, na
 * organizaciju placanja, u transakciji u kojoj OnlinePaymentService::settle() radi.
 */
final class ConfirmDepositOnPayment
{
    public function __construct(
        private readonly DepositService $deposits,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function handle(PaymentCompleted $event): void
    {
        $this->variable->set($event->organizationId);

        $this->tenant->runFor($event->organizationId, function () use ($event): void {
            $payment = Payment::query()->find($event->paymentId);

            if ($payment instanceof Payment) {
                $this->deposits->onPaymentCompleted($payment);
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use App\Models\Payment;

/**
 * Bira RefundGateway iz `payments.refunds.driver`: null/prazno = iskljuceno (povrat je rucni),
 * `fake` (samo van produkcije), `monri`, `skrill`. Nepoznata vrijednost = iskljuceno (fail-closed).
 * Test moze predati vlastiti adapter kroz `override()`.
 */
final class RefundGatewaySelector
{
    private ?RefundGateway $override = null;

    public function override(?RefundGateway $gateway): void
    {
        $this->override = $gateway;
    }

    public function for(Payment $payment): ?RefundGateway
    {
        $gateway = $this->override ?? $this->configured();

        return $gateway !== null && $gateway->supports($payment) ? $gateway : null;
    }

    private function configured(): ?RefundGateway
    {
        $driver = config('payments.refunds.driver');

        return match (is_string($driver) ? $driver : '') {
            'fake' => app()->environment('production') ? null : new FakeRefundGateway,
            'monri' => new MonriRefundGateway,
            'skrill' => new SkrillRefundGateway,
            default => null,
        };
    }
}

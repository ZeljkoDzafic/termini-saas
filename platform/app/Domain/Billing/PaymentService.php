<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\InvalidPaymentMethodException;
use App\Domain\Billing\Exceptions\InvalidPaymentTransitionException;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * T1206: `payments.method` / `payments.status` CHECK-ovi (db/schema.sql sekcija 09). record()
 * validira `method` PRIJE upisa (isti fail-fast obrazac kao PriceItemService) — novo placanje
 * uvijek pocinje kao 'pending' i dalje se mijenja preko markCompleted/markFailed/refund uz
 * ALLOWED_TRANSITIONS (isti stil kao TreatmentPlanService::ALLOWED_TRANSITIONS).
 */
final class PaymentService
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_TRANSITIONS = [
        'pending' => ['completed', 'failed'],
        'completed' => ['refunded'],
        'failed' => [],
        'refunded' => [],
    ];

    public function record(Invoice $invoice, string $method, float $amount, ?string $providerReference = null): Payment
    {
        $paymentMethod = PaymentMethod::tryFrom($method) ?? throw InvalidPaymentMethodException::forMethod($method);

        return Payment::create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'currency' => $invoice->currency,
            'method' => $paymentMethod,
            'status' => PaymentStatus::Pending,
            'provider_reference' => $providerReference,
        ]);
    }

    public function markCompleted(Payment $payment): Payment
    {
        return $this->transition($payment, PaymentStatus::Completed, ['paid_at' => CarbonImmutable::now()]);
    }

    public function markFailed(Payment $payment): Payment
    {
        return $this->transition($payment, PaymentStatus::Failed);
    }

    public function refund(Payment $payment): Payment
    {
        return $this->transition($payment, PaymentStatus::Refunded);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transition(Payment $payment, PaymentStatus $newStatus, array $extra = []): Payment
    {
        $allowed = self::ALLOWED_TRANSITIONS[$payment->status->value];

        if (! in_array($newStatus->value, $allowed, true)) {
            throw InvalidPaymentTransitionException::forStatuses($payment->status, $newStatus);
        }

        $payment->forceFill([...$extra, 'status' => $newStatus])->save();

        return $payment;
    }
}

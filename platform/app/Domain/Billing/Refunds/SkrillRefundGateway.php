<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use App\Enums\PaymentMethod;
use App\Models\Payment;

/**
 * Adapter za Skrill povrat (flag `payments.refunds.driver = skrill`). Isto kao MonriRefundGateway:
 * nema izmisljenog API poziva. Skrill povrat koristi poseban API (ne `secret_word` iz status_url IPN-a),
 * a zahtjev i autentikaciju treba potvrditi iz Skrill dokumentacije prije implementacije.
 */
final class SkrillRefundGateway implements RefundGateway
{
    public function identifier(): string
    {
        return 'skrill';
    }

    public function supports(Payment $payment): bool
    {
        return $payment->method === PaymentMethod::Wallet;
    }

    public function refund(Payment $payment, string $amount): RefundResult
    {
        // TODO(skrill-docs): zahtjev prema Skrill API-ju nakon potvrde dokumentacije.
        throw RefundFailedException::because($this->identifier(), 'adapter ceka potvrdu API dokumentacije');
    }
}

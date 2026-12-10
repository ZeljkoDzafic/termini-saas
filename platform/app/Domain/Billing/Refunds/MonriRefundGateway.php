<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use App\Enums\PaymentMethod;
use App\Models\Payment;

/**
 * Adapter za Monri povrat (flag `payments.refunds.driver = monri`). NAMJERNO NIJE IMPLEMENTIRAN prema
 * izmisljenom API-ju: tacan endpoint, autentikacija, formula digesta i jedinice iznosa moraju doci iz
 * zvanicne Monri dokumentacije (vidi pitanja u MonriGateway::refund). Dok to nije potvrdjeno i
 * `payments.refunds.monri.docs_confirmed` nije true, svaki poziv baca RefundFailedException i
 * depozit ostaje `refund_pending` (rucni povrat u Monri panelu), nikad tiho "uspjesan" povrat.
 */
final class MonriRefundGateway implements RefundGateway
{
    public function identifier(): string
    {
        return 'monri';
    }

    public function supports(Payment $payment): bool
    {
        return $payment->method === PaymentMethod::Card;
    }

    public function refund(Payment $payment, string $amount): RefundResult
    {
        // TODO(monri-docs): zahtjev prema Monri Transaction API-ju nakon potvrde dokumentacije.
        throw RefundFailedException::because($this->identifier(), 'adapter ceka potvrdu API dokumentacije (docs_confirmed)');
    }
}

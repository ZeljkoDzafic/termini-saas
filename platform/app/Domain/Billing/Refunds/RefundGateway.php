<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use App\Models\Payment;

/**
 * Povrat uplate kroz provajdera (spec 004 X16 / T-10). Odvojen od PaymentGateway jer se ukljucuje
 * zasebnim flagom (`payments.refunds.driver`): bez njega svaki povrat ostaje `refund_pending` i biznis
 * ga vraca rucno. Implementacija NIKAD ne mijenja stanje uplate ni depozita; to ostaje na
 * PaymentService i DepositService (jedino mjesto promjene stanja).
 */
interface RefundGateway
{
    public function identifier(): string;

    /**
     * Da li ovaj adapter moze vratiti ovu uplatu (metod placanja i provajder).
     */
    public function supports(Payment $payment): bool;

    /**
     * @param  numeric-string  $amount
     *
     * @throws RefundFailedException kad provajder odbije ili je nedostupan; pozivalac tada ostavlja `refund_pending`
     */
    public function refund(Payment $payment, string $amount): RefundResult;
}

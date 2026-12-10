<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use App\Enums\PaymentMethod;
use App\Models\Payment;

/**
 * Lazni provajder za razvoj i testove (`payments.refunds.driver = fake`; selektor ga odbija u produkciji).
 * Pamti pozive i moze simulirati odbijanje.
 */
final class FakeRefundGateway implements RefundGateway
{
    /** @var list<array{payment_id: string, amount: string}> */
    public array $calls = [];

    public function __construct(private readonly bool $accept = true, private readonly bool $throw = false) {}

    public function identifier(): string
    {
        return 'fake';
    }

    public function supports(Payment $payment): bool
    {
        return in_array($payment->method, [PaymentMethod::Card, PaymentMethod::Wallet], true);
    }

    public function refund(Payment $payment, string $amount): RefundResult
    {
        $this->calls[] = ['payment_id' => $payment->id, 'amount' => $amount];

        if ($this->throw) {
            throw RefundFailedException::because('fake', 'simulirana greska');
        }

        return new RefundResult('fake', 'fake-refund-'.$payment->id, $this->accept);
    }
}

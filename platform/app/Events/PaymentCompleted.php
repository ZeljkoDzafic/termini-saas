<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Emitovan iz Billing\Gateway\OnlinePaymentService kad verifikovan callback provajdera potvrdi
 * placanje (`pending` -> `completed`). Ne nosi iznos ni podatke o placanju, samo reference.
 */
final class PaymentCompleted
{
    use Dispatchable;

    public function __construct(
        public readonly string $paymentId,
        public readonly string $organizationId,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Rezultat refundacije kod provajdera. Ne mijenja `payments.status` sam — to ostaje na
 * PaymentService::refund() i njegovim ALLOWED_TRANSITIONS pravilima, da postoji samo JEDNO mjesto
 * gdje se stanje placanja mijenja.
 */
final readonly class GatewayRefund
{
    public function __construct(
        public string $gateway,
        public string $providerReference,
        public bool $accepted,
    ) {}
}

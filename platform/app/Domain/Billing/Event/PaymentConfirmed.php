<?php

declare(strict_types=1);

namespace App\Domain\Billing\Event;

/**
 * 'payment.confirmed': uplata PRETPLATE platforme je potvrdjena (rucno od platformskog admina ili potpisanim webhookom provajdera).
 * Hook za fiskalni/racunovodstveni sloj; da li pretplata biznisa trazi fiskalni racun je otvoreno pitanje (vidi docs/PAYMENTS.md) i
 * ovdje se NE rjesava. Nosi samo identifikatore i iznos (moze biti null kad provajder iznos ne javlja), nikad tajne ni sirovo tijelo webhooka.
 */
final class PaymentConfirmed
{
    public const string NAME = 'payment.confirmed';

    public function __construct(
        public readonly string $paymentId,
        public readonly string $organizationId,
        public readonly string $driver,
        public readonly ?int $amountMinor,
        public readonly ?string $currency,
        public readonly string $referenceNumber,
        public readonly ?string $confirmedByUserId,
    ) {}
}

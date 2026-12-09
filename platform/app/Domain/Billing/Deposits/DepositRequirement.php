<?php

declare(strict_types=1);

namespace App\Domain\Billing\Deposits;

/**
 * Depozit koji se TRAZI za konkretnu rezervaciju (usluga + lokacija): iznos u valuti racuna.
 */
final readonly class DepositRequirement
{
    /**
     * @param  numeric-string  $amount
     */
    public function __construct(
        public string $amount,
        public string $currency,
        public int $holdMinutes,
        public int $refundNoticeHours,
    ) {}
}

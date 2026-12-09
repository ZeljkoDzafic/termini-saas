<?php

declare(strict_types=1);

namespace App\Domain\Billing\Deposits;

use App\Domain\Billing\Gateway\GatewayRedirect;
use Carbon\CarbonImmutable;

/**
 * Sve sto javna stranica treba da klijenta posalje na uplatu depozita: hostovana forma provajdera
 * (bez ijednog kartičnog podatka), iznos i rok drzanja termina.
 */
final readonly class DepositCheckout
{
    public function __construct(
        public GatewayRedirect $redirect,
        public string $amount,
        public string $currency,
        public CarbonImmutable $expiresAt,
        public int $refundNoticeHours,
    ) {}
}

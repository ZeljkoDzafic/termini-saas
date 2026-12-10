<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

final readonly class RefundResult
{
    public function __construct(
        public string $gateway,
        public string $reference,
        public bool $accepted,
    ) {}
}

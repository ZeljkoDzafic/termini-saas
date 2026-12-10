<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

final readonly class CheckoutSession
{
    public function __construct(public string $url, public string $reference) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

final readonly class CheckoutSession
{
    /**
     * @param  array<string, string>  $instructions  oznaka => vrijednost za rucno placanje (uplatnica/virman); prazno za redirect provajdera
     */
    public function __construct(public string $url, public string $reference, public array $instructions = []) {}
}

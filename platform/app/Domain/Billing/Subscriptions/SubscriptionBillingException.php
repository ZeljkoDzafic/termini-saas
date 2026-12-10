<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use RuntimeException;

final class SubscriptionBillingException extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}

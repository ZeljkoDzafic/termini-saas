<?php

declare(strict_types=1);

namespace App\Domain\Billing\Refunds;

use RuntimeException;

final class RefundFailedException extends RuntimeException
{
    public static function because(string $gateway, string $reason): self
    {
        return new self("Povrat kroz {$gateway} nije uspio: {$reason}");
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\PaymentStatus;
use LogicException;

/**
 * Baceno kad PaymentService pokusa prelaz statusa koji nije u ALLOWED_TRANSITIONS (npr.
 * `failed` -> `completed`) — vidi PaymentService za tacnu mapu dozvoljenih prelaza.
 */
final class InvalidPaymentTransitionException extends LogicException
{
    public static function forStatuses(PaymentStatus $from, PaymentStatus $to): self
    {
        return new self(sprintf(
            "Prelaz placanja iz '%s' u '%s' nije dozvoljen.",
            $from->value,
            $to->value,
        ));
    }
}

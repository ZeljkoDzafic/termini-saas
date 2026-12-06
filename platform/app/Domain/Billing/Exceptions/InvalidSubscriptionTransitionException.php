<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\SubscriptionStatus;
use LogicException;

/**
 * Baceno kad SubscriptionService pokusa prelaz statusa koji nije u ALLOWED_TRANSITIONS (npr.
 * `cancelled` -> `active`) — vidi SubscriptionService za tacnu mapu dozvoljenih prelaza.
 */
final class InvalidSubscriptionTransitionException extends LogicException
{
    public static function forStatuses(SubscriptionStatus $from, SubscriptionStatus $to): self
    {
        return new self(sprintf(
            "Prelaz pretplate iz '%s' u '%s' nije dozvoljen.",
            $from->value,
            $to->value,
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\InvoiceStatus;
use LogicException;

/**
 * Baceno kad InvoiceService pokusa prelaz statusa koji nije u ALLOWED_TRANSITIONS (npr. `void`
 * -> `paid`) — vidi InvoiceService za tacnu mapu dozvoljenih prelaza.
 */
final class InvalidInvoiceTransitionException extends LogicException
{
    public static function forStatuses(InvoiceStatus $from, InvoiceStatus $to): self
    {
        return new self(sprintf(
            "Prelaz fakture iz '%s' u '%s' nije dozvoljen.",
            $from->value,
            $to->value,
        ));
    }
}

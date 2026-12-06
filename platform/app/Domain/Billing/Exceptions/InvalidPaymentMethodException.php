<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\PaymentMethod;
use LogicException;

/**
 * Baceno PRIJE upisa kad `$method` proslijedjen u PaymentService::record() nije jedna od
 * vrijednosti dozvoljenih CHECK constraintom nad `payments.method` (db/schema.sql sekcija 09).
 */
final class InvalidPaymentMethodException extends LogicException
{
    public static function forMethod(string $method): self
    {
        return new self(sprintf(
            "Nacin placanja '%s' nije podrzan. Dozvoljene vrijednosti: %s.",
            $method,
            implode(', ', PaymentMethod::values()),
        ));
    }
}

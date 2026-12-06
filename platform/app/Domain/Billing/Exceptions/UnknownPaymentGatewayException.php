<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use InvalidArgumentException;

/**
 * Baceno kad ime provajdera ne odgovara nijednoj implementaciji koju GatewaySelector zna napraviti
 * (npr. neispravan {gateway} segment u callback ruti, ili tipfeler u PAYMENTS_DEFAULT_GATEWAY).
 */
final class UnknownPaymentGatewayException extends InvalidArgumentException
{
    /**
     * @param  list<string>  $supported
     */
    public static function forIdentifier(string $identifier, array $supported): self
    {
        return new self(sprintf(
            "Payment gateway '%s' nije podrzan. Podrzani: %s.",
            $identifier,
            implode(', ', $supported),
        ));
    }
}

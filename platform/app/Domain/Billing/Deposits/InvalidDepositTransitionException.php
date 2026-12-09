<?php

declare(strict_types=1);

namespace App\Domain\Billing\Deposits;

use App\Enums\DepositStatus;
use LogicException;

/**
 * Baceno kad se trazi radnja koja nije dozvoljena u trenutnom stanju depozita (npr. povrat depozita
 * koji nije uplacen). Isti stil kao InvalidPaymentTransitionException.
 */
final class InvalidDepositTransitionException extends LogicException
{
    public static function forAction(DepositStatus $from, string $action): self
    {
        return new self(sprintf("Radnja '%s' nije dozvoljena za depozit u stanju '%s'.", $action, $from->value));
    }
}

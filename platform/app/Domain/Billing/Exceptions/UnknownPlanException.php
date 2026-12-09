<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use InvalidArgumentException;

/**
 * Baceno kad se trazi plan kojeg nema u config/plans.php (typo ili uklonjen plan). Nepoznat plan
 * se nikad tiho ne prihvata: EntitlementService bi ga ionako tretirao kao `free`.
 */
final class UnknownPlanException extends InvalidArgumentException
{
    public static function forCode(string $code): self
    {
        return new self(sprintf("Plan '%s' ne postoji u config/plans.php.", $code));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;

/**
 * Grupni termin je popunjen (ADR T-0001 korak 4).
 */
final class GroupSessionFullException extends RuntimeException
{
    public function __construct(string $message = 'Grupni termin je popunjen.')
    {
        parent::__construct($message);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use RuntimeException;

/**
 * Trazeni termin vise nema slobodnog stola (ili kombinacije): ponovna provjera u transakciji ili EXCLUDE ogranicenje je odbilo dodjelu.
 */
final class TableNotAvailableException extends RuntimeException
{
    public function __construct(string $message = 'Za trazeni termin nema slobodnog stola.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}

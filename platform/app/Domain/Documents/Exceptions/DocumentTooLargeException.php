<?php

declare(strict_types=1);

namespace App\Domain\Documents\Exceptions;

use InvalidArgumentException;

/**
 * spec.md US-05 acceptance: "veličina ... se validira." Vidi DocumentPolicy.
 */
final class DocumentTooLargeException extends InvalidArgumentException
{
    public static function forSize(int $sizeBytes, int $maxBytes): self
    {
        return new self(sprintf(
            'Velicina dokumenta (%d B) prelazi dozvoljeni maksimum (%d B) ili je nevazeca.',
            $sizeBytes,
            $maxBytes,
        ));
    }
}

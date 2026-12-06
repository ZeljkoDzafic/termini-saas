<?php

declare(strict_types=1);

namespace App\Domain\Documents\Exceptions;

use InvalidArgumentException;

/**
 * spec.md US-05 acceptance: "dozvoljeni tip ... se validira." Vidi DocumentPolicy.
 */
final class UnsupportedDocumentTypeException extends InvalidArgumentException
{
    public static function forType(string $mimeType): self
    {
        return new self(sprintf('MIME tip "%s" nije dozvoljen za upload dokumenta.', $mimeType));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram\Exceptions;

use InvalidArgumentException;

/**
 * Ustav §6: terminologija zuba podrzava FDI numeraciju. Bacena kad string ne odgovara vazecoj
 * FDI (ISO 3950) notaciji — vidi App\Domain\Clinical\Odontogram\FdiToothCode.
 */
final class InvalidFdiToothCodeException extends InvalidArgumentException
{
    public static function forCode(string $code): self
    {
        return new self(sprintf(
            '"%s" nije validan FDI kod zuba (stalni: 11-18/21-28/31-38/41-48, mlijecni: 51-55/61-65/71-75/81-85).',
            $code,
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use RuntimeException;

final class InsufficientLoyaltyPointsException extends RuntimeException
{
    public function __construct(public readonly int $available)
    {
        parent::__construct('Klijent nema dovoljno bodova.');
    }
}

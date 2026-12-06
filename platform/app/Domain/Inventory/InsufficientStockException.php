<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use RuntimeException;

final class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly string $available)
    {
        parent::__construct('Nema dovoljno na stanju.');
    }
}

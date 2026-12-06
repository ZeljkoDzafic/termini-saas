<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use RuntimeException;

/**
 * Uplata veca od preostalog duga racuna. Preplata se ne evidentira kao uplata po racunu.
 */
final class PaymentExceedsBalanceException extends RuntimeException
{
    public function __construct(public readonly string $balance)
    {
        parent::__construct('Iznos uplate je veci od preostalog duga racuna.');
    }
}

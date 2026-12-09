<?php

declare(strict_types=1);

namespace App\Domain\Billing\Deposits;

use RuntimeException;

/**
 * Baceno kad se depozit vise ne moze platiti: istekao je, vec je placen ili platni provajder vise
 * nije podesen. Pozivalac (javno zakazivanje) oslobadja termin i pokazuje neutralnu poruku.
 */
final class DepositNotPayableException extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('Depozit se ne moze platiti: '.$reason.'.');
    }
}

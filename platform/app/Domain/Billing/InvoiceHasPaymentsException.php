<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use RuntimeException;

/**
 * Racun sa zavrsenim uplatama se ne stornira; novac se vraca kroz PaymentService::refund().
 */
final class InvoiceHasPaymentsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Racun sa uplatama se ne moze stornirati.');
    }
}

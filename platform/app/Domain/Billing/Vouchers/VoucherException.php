<?php

declare(strict_types=1);

namespace App\Domain\Billing\Vouchers;

use RuntimeException;

/**
 * Bon se ne moze iskoristiti ili izdati. `reason` je stabilan kod za UI poruku
 * (practice.vouchers.errors.<reason>); poruka izuzetka je tehnicka.
 */
final class VoucherException extends RuntimeException
{
    public const string NOT_FOUND = 'not_found';

    public const string NOT_ACTIVE = 'not_active';

    public const string EXPIRED = 'expired';

    public const string CURRENCY_MISMATCH = 'currency_mismatch';

    public const string AMOUNT_TOO_HIGH = 'amount_too_high';

    public const string INVOICE_NOT_PAYABLE = 'invoice_not_payable';

    public const string INVALID_AMOUNT = 'invalid_amount';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('Bon: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}

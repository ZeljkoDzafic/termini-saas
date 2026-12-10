<?php

declare(strict_types=1);

namespace App\Domain\Billing\Packages;

use RuntimeException;

/**
 * Paket se ne moze prodati ili iskoristiti. `reason` je stabilan kod za UI poruku
 * (practice.packages.errors.<reason>); poruka izuzetka je tehnicka.
 */
final class PackageException extends RuntimeException
{
    public const string NOT_ACTIVE = 'not_active';

    public const string EXPIRED = 'expired';

    public const string EXHAUSTED = 'exhausted';

    public const string WRONG_CLIENT = 'wrong_client';

    public const string WRONG_SERVICE = 'wrong_service';

    public const string CURRENCY_MISMATCH = 'currency_mismatch';

    public const string INVOICE_NOT_PAYABLE = 'invoice_not_payable';

    public const string OFFER_INACTIVE = 'offer_inactive';

    public const string NOTHING_TO_RESTORE = 'nothing_to_restore';

    private function __construct(public readonly string $reason)
    {
        parent::__construct('Paket: '.$reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}

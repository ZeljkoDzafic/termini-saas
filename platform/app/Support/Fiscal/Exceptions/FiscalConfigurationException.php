<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Exceptions;

final class FiscalConfigurationException extends FiscalException
{
    public static function missing(string $field): self
    {
        return new self(sprintf("Fiskalna konfiguracija nije potpuna: '%s'.", $field));
    }

    public static function invalid(string $field): self
    {
        return new self(sprintf("Fiskalna konfiguracija nije ispravna: '%s'.", $field));
    }
}

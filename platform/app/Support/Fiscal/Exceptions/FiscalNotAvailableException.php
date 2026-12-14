<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Exceptions;

/** Jurisdikcija nema javnu specifikaciju / podrzanu integraciju. Nista se ne izdaje. */
final class FiscalNotAvailableException extends FiscalException
{
    public static function forJurisdiction(string $jurisdiction): self
    {
        return new self(sprintf("Fiskalizacija za jurisdikciju '%s' nije dostupna (nema podrzane integracije).", $jurisdiction));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\PriceType;
use LogicException;

/**
 * Baceno PRIJE upisa u bazu kad kombinacija price_type/amount_min/amount_max ne odgovara
 * compound CHECK constraintu nad `price_items` (db/schema.sql sekcija 09):
 *   fixed               -> amount_min POSTAVLJEN, amount_max NULL
 *   range               -> oba POSTAVLJENA, amount_min <= amount_max
 *   estimate_after_exam -> oba mogu biti bilo sta (CHECK ne postavlja dodatni uslov za ovu granu)
 *
 * Vidi App\Domain\Billing\PriceItemService — aplikacijska provjera je fail-fast UX, DB CHECK
 * ostaje stvarna linija odbrane (PriceItemServiceTest to dokazuje direktnim upisom mimo servisa).
 */
final class InvalidPriceItemException extends LogicException
{
    public static function forCombination(PriceType $priceType, ?float $amountMin, ?float $amountMax): self
    {
        return new self(sprintf(
            "Kombinacija price_type='%s', amount_min=%s, amount_max=%s ne zadovoljava CHECK constraint nad price_items.",
            $priceType->value,
            $amountMin === null ? 'NULL' : (string) $amountMin,
            $amountMax === null ? 'NULL' : (string) $amountMax,
        ));
    }
}

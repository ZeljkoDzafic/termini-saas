<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Models\PriceItem;
use LogicException;

/**
 * Baceno kad InvoiceService::issue() dobije referencu na stavku cjenovnika ciji price_type nije
 * 'fixed'. `db/schema.sql` sekcija 09 nema zasebnu invoice_line_items tabelu koja bi mogla nositi
 * POTVRDJEN iznos po stavci nakon pregleda/dogovora — bez nje, 'range' i 'estimate_after_exam'
 * stavke nemaju jedan tacan broj (to im je namjena: cijena se odredjuje kasnije), pa bi automatsko
 * uracunavanje (npr. tiho uzimanje amount_min kao "procjene") pogresno predstavilo stvarno
 * naplacen iznos na fakturi. Ovo je namjerno prijavljena granica dosega T1206, ne popunjena
 * pretpostavkom (AGENTS.md "ne popunjavaj rupu pretpostavkom").
 */
final class IndeterminatePriceItemException extends LogicException
{
    public static function forPriceItem(PriceItem $priceItem): self
    {
        return new self(sprintf(
            "Stavka cjenovnika '%s' (id=%s, price_type='%s') nema jednoznacan iznos i ne moze se ".
            'automatski uracunati u fakturu bez zasebne tabele stavki koja bi nosila potvrdjen iznos.',
            $priceItem->name,
            $priceItem->id,
            $priceItem->price_type->value,
        ));
    }
}

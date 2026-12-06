<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

/**
 * Baceno kad iznos fakture nije numericki string, a treba uci u bcmath racun placanja (npr.
 * pretvaranje u minor unite za Monri form digest).
 *
 * Zasto izuzetak, a ne cast: `invoices.total_amount` je numeric(10,2) kolona sa `decimal:2` castom,
 * pa je numericki string OCEKIVANJE, ne garancija tipa (NULL kolona, prazan string ili iznos iz
 * migracije podataka zapisan sa zapetom prosli bi kao obican string). `(float)` cast bio bi tiha
 * greska nad novcem — iznos bi se izracunao pogresno i potpisao u formu, pa bi pacijentu bio
 * naplacen drugi iznos od fakturisanog, a digest bi taj pogresan iznos ucinio "valjanim". Pad
 * naplate je manje zlo: ponovljiv je i vidljiv, pogresna naplata nije (isti fail-closed smjer kao
 * InvoiceService::sumPriceItems i FiscalizationRouter).
 *
 * Poruka nosi samo identifikator provajdera i ID fakture — nikad sam iznos ni bilo koji podatak o
 * pacijentu (AGENTS.md pravilo 7).
 */
final class InvalidGatewayAmountException extends RuntimeException
{
    public static function forInvoice(string $gateway, string $invoiceId): self
    {
        return new self(sprintf(
            "Faktura %s nema numericki `total_amount`, pa se iznos za provajdera '%s' ne moze ".
            'izracunati. Placanje je prekinuto — iznos se nikad ne pretvara castom ni pogadja.',
            $invoiceId,
            $gateway,
        ));
    }
}

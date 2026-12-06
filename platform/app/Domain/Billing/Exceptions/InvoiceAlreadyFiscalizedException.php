<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Models\Invoice;
use RuntimeException;

/**
 * Baceno kad se pokusa fiskalizovati faktura koja vec ima fiskalni trag.
 *
 * Dvostruko fiskalizovan racun znaci DVA PUTA prijavljen isti promet — poreski prekrsaj, ne
 * aplikativna sitnica. Unique indeks `idx_invoices_fiscal_receipt` na
 * (fiscal_jurisdiction, fiscal_receipt_number) hvata samo slucaj u kojem provajder vrati ISTI
 * broj racuna; ako vrati NOVI broj (a to je normalno ponasanje fiskalnog uredjaja — svaki poziv
 * je novi racun), indeks nista ne prijavljuje. Zato provjera MORA biti u kodu, prije poziva
 * provajdera, i pod redovnim zakljucavanjem (SELECT ... FOR UPDATE) da dva paralelna workera ne
 * prodju oba.
 */
final class InvoiceAlreadyFiscalizedException extends RuntimeException
{
    public static function forInvoice(Invoice $invoice): self
    {
        return new self(sprintf(
            'Faktura %s je vec fiskalizovana (jurisdiction=%s, fiscal_receipt_number=%s, '.
            'fiscalized_at=%s) i ne smije se fiskalizovati drugi put — to bi bio dvostruko '.
            'prijavljen promet. Za ispravku vec izdatog fiskalnog racuna koristi postupak '.
            'storniranja te poreske uprave, ne ponovnu fiskalizaciju.',
            $invoice->id,
            // `->` a ne `?->` unutar `??`: `??` koristi isset() semantiku, pa nepostavljena
            // jurisdikcija vec daje 'NULL' — nullsafe bi tu bio mrtav kod (nullsafe.neverNull).
            $invoice->fiscal_jurisdiction->value ?? 'NULL',
            $invoice->fiscal_receipt_number ?? 'NULL',
            $invoice->fiscalized_at?->toIso8601String() ?? 'NULL',
        ));
    }
}

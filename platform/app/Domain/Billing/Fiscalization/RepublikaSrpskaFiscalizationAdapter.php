<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\Exceptions\FiscalJurisdictionNotConfiguredException;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;

/**
 * Republika Srpska (`ba-srp`) u STAROM sinkronom toku (FiscalizationRouter) NE fiskalizuje nista.
 *
 * Raniji skelet je pretpostavljao "uredjaj-orijentisan" model i izmisljenu putanju `/fiskalni-racun`.
 * To je bila pogresna premisa: RS ima centralni sistem Poreske uprave (SUF), a racun izdaje ESIR
 * (OFS P5 EFU: ESIR + L-PFR + bezbjednosni element). Ispravna integracija je
 * App\Support\Fiscal\Ofs\OfsRsFiscalAdapter, koja se poziva iskljucivo kroz outbox
 * (App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxService), nikad iz sinkrone transakcije.
 *
 * Ova klasa postoji da FiscalizationRouter ostane fail-closed za organizaciju u RS koja NEMA
 * ukljucen OFS mod (fiscal_settings.mode = off): faktura ostaje 'issued', a fiskalni racun izdaje
 * ordinacija na svom uredjaju (rezim external_device).
 */
final class RepublikaSrpskaFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::BosniaSrpska;
    }

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        throw FiscalJurisdictionNotConfiguredException::disabled($this->jurisdiction());
    }
}

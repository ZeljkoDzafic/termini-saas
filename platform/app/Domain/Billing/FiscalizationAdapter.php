<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\Invoice;

/**
 * FR-007 ("fakturisanje spremno za lokalnu fiskalizaciju kroz adapter, ne hardkodovan provajder")
 * — isti obrazac kao App\Domain\Directory\Geocoding\GeocoderInterface: InvoiceService zavisi
 * SAMO od ovog interfejsa, nikad direktno od konkretnog fiskalnog provajdera.
 *
 * Implementacije:
 *
 *  - App\Domain\Billing\Fiscalization\FiscalizationRouter — ovo se binduje u AppServiceProvider.
 *    Sam ne govori nijedan fiskalni protokol; odredi jurisdikciju organizacije
 *    (organizations.country_code + subdivision_code) i delegira na jedan od cetiri jurisdikcijska
 *    adaptera, pa upise fiskalni trag na fakturu. Fail-closed za nepoznatu jurisdikciju.
 *  - App\Domain\Billing\Fiscalization\{Serbia,NorthMacedonia}FiscalizationAdapter
 *    — po jurisdikciji. VAZNO: tacan protokol i format polja NISU potvrdjeni iz zvanicne
 *    dokumentacije poreskih uprava; vidi docblock svakog adaptera.
 *  - Republika Srpska (`ba-srp`) se NE fiskalizuje kroz ovaj sinkroni interfejs nego kroz OFS outbox
 *    (App\Domain\Billing\Fiscalization\Ofs, App\Support\Fiscal\Ofs\OfsRsFiscalAdapter, ADR-0027);
 *    FBiH nema integraciju (fail-closed). Ovdje su RS/FBiH adapteri samo fail-closed zamjena.
 *  - App\Domain\Billing\NullFiscalizationAdapter — samo lokalno/test, nikad produkcija.
 *
 * Napomena za implementatore: implementacija MORA biti idempotentna na nivou fakture ili se koristi
 * kroz FiscalizationRouter, koji tu provjeru radi pod zakljucanim redom. Dva fiskalna racuna za
 * istu fakturu su dvostruko prijavljen promet.
 */
interface FiscalizationAdapter
{
    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference;
}

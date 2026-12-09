<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * Fiskalizacija za Sjevernu Makedoniju (`mk`) — UJP (Uprava za javni prihodi).
 *
 * ======================================================================================
 * NEPOTVRDJEN PROTOKOL — MORA BITI OVJEREN PRIJE PRODUKCIJE
 * ======================================================================================
 * Ovo je INTEGRACIONI SKELET, ne provjerena implementacija makedonskog fiskalnog protokola. Tacan
 * protokol, nazivi i format polja, obavezna polja i postupak storniranja MORAJU biti potvrdjeni iz
 * zvanicne dokumentacije UPRAVE ZA JAVNI PRIHODI (UJP) i ovjereni kod OVLASTENOG SERVISERA /
 * INTEGRATORA fiskalne opreme u Sjevernoj Makedoniji prije produkcije. Nijedno polje ispod nije
 * verifikovano protiv stvarnog uredjaja.
 *
 * Ono sto oblikuje ovaj adapter na nivou arhitekture: Sjeverna Makedonija je uredjaj-orijentisana
 * (fiskalni aparati/printeri kod obveznika, uz ovlastenog servisera), ne centralni online servis u
 * realnom vremenu kao srbijanski SUF. Zato je `endpoint` lokalni fiskalni servis/uredjaj (ili
 * middleware ovlastenog servisera), nikad javni drzavni endpoint.
 *
 * OTVORENA PITANJA za ovlastenog servisera (svjesno neodgovorena u kodu):
 *  - TODO: Tacan transportni protokol uredjaja (HTTP/JSON, XML, serijski, proprietarni SDK)?
 *  - TODO: Tacna obavezna polja (EDB/danocen broj, oznaka poreske stope, broj operatera, oznaka
 *    poslovnog prostora, serijski broj fiskalnog aparata)?
 *  - TODO: Sta je tacno trajni "broj fiskalnog racuna" i kako se formira?
 *  - TODO: Tacna oznaka poreske stope u Sjevernoj Makedoniji (bira se konfiguracijom, potvrdjuje ovlasteni serviser).
 *  - TODO: Postupak storniranja vec fiskalizovanog racuna (nije implementiran).
 *  - TODO: Valuta — faktura u ovom sistemu default-uje na BAM (InvoiceService::issue), a fiskalni
 *    racun u MK mora biti u MKD. Konverzija valute NIJE implementirana i ovaj adapter je NE radi
 *    tiho; jurisdikcija ocekuje da `invoices.currency` vec bude tacna. Ovo je prijavljena rupa.
 *
 * Ustav §7: salje se iznos, valuta, vrijeme i ID fakture — nikad naziv stavke cjenovnika, dijagnoza
 * ni anamneza (vidi HttpFiscalizationAdapter::fiscalSafeInvoiceFields()).
 */
final class NorthMacedoniaFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::NorthMacedonia;
    }

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        $settings = FiscalizationSettings::load($this->jurisdiction());

        $deviceId = $settings->required('device_id');
        $taxNumber = $settings->required('tax_number');
        $operatorId = $settings->optional('operator_id');
        $businessUnit = $settings->optional('business_unit');

        $fields = $this->fiscalSafeInvoiceFields($invoice);

        $response = $this->postJson(
            invoice: $invoice,
            settings: $settings,
            // TODO (ovlasteni serviser MK): tacna putanja nije potvrdjena.
            path: '/ujp/fiscal-receipts',
            body: [
                'device_id' => $deviceId,
                'tax_number' => $taxNumber,
                'operator_id' => $operatorId,
                'business_unit' => $businessUnit,
                'external_document_id' => $fields['invoice_id'],
                'total_amount' => $fields['total_amount'],
                'currency' => $fields['currency'],
                'issued_at' => $fields['issued_at'],
                // TODO (ovlasteni serviser MK): oznaka poreske stope nije potvrdjena — konfiguracija,
                // ne konstanta u kodu.
                'tax_label' => $settings->required('tax_label'),
            ],
            headers: array_filter(['X-Api-Key' => $settings->optional('api_key')]),
        );

        // TODO (ovlasteni serviser MK): naziv polja u odgovoru NIJE potvrdjen.
        $receiptNumber = $this->requiredField($response, 'receipt_number', $invoice);

        return new FiscalReceiptReference(
            reference: $receiptNumber,
            issuedAt: CarbonImmutable::now(),
            jurisdiction: $this->jurisdiction(),
            payload: FiscalPayload::fromArray([
                'jurisdiction' => $this->jurisdiction()->value,
                'adapter' => self::class,
                'invoice_id' => $fields['invoice_id'],
                'total_amount' => $fields['total_amount'],
                'currency' => $fields['currency'],
                'requested_at' => $fields['issued_at'],
                'receipt_number' => $receiptNumber,
                'device_id' => $deviceId,
                'device_serial' => $this->optionalField($response, 'device_serial'),
                'counter' => $this->optionalField($response, 'counter'),
                'tin' => $taxNumber,
                'business_unit' => $businessUnit,
                'operator_id' => $operatorId,
                'provider_status' => $this->optionalField($response, 'status'),
            ]),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * Fiskalizacija za Republiku Srpsku (`ba-srp`).
 *
 * ======================================================================================
 * NEPOTVRDJEN PROTOKOL — MORA BITI OVJEREN PRIJE PRODUKCIJE
 * ======================================================================================
 * Ovo je INTEGRACIONI SKELET, ne provjerena implementacija fiskalnog protokola Republike Srpske.
 * Tacan protokol, nazivi i format polja, obavezna polja, potpisivanje i postupak storniranja MORAJU
 * biti potvrdjeni iz zvanicne dokumentacije PORESKE UPRAVE REPUBLIKE SRPSKE i OVJERENI KOD
 * OVLASTENOG SERVISERA / INTEGRATORA fiskalnih sistema u RS prije produkcije. Nijedno polje ispod
 * nije verifikovano protiv stvarnog uredjaja — ne tretiraj ga kao provjerenu cinjenicu.
 *
 * Arhitekturno bitna cinjenica (i razlog zasto je ovo ODVOJEN adapter od FBiH, a ne isti sa drugom
 * konfiguracijom): fiskalizacija u BiH NIJE drzavna nego ENTITETSKA. Republika Srpska ima sopstveni
 * zakonski okvir i sopstvenu poresku upravu, odvojenu od FBiH — obveznik u Banjoj Luci i obveznik u
 * Sarajevu prijavljuju promet razlicitim organima, po razlicitim pravilima, razlicitim uredjajima.
 * Zato `organizations.subdivision_code` (BA-BIH vs BA-SRP) odlucuje adapter, a ne `country_code`.
 * Kao i FBiH, RS je uredjaj-orijentisana (fiskalni uredjaji/printeri kod obveznika), ne centralni
 * online servis u realnom vremenu — `endpoint` je lokalni fiskalni servis/uredjaj.
 *
 * OTVORENA PITANJA za ovlastenog servisera u RS (svjesno neodgovorena u kodu):
 *  - TODO: Tacan transportni protokol lokalnog uredjaja/middlewarea (HTTP/JSON, XML, serijski,
 *    proprietarni SDK)? Ako uredjaj ne govori HTTP, potreban je middleware koji definise ugovor.
 *  - TODO: Tacna obavezna polja (JIB/PDV broj, oznaka poreske stope, broj operatera, oznaka
 *    poslovnog prostora, IBFM/oznaka fiskalnog modula)?
 *  - TODO: Sta je tacno trajni "broj fiskalnog racuna" u RS i kako se formira?
 *  - TODO: Postupak storniranja/reklamacije vec fiskalizovanog racuna (nije implementiran).
 *  - TODO: Tacna oznaka poreske stope u RS (bira se konfiguracijom, potvrdjuje ovlasteni serviser).
 *  - TODO (produktno, ne tehnicki): da li se za RS trazi i drugaciji format/jezik racuna
 *    (cirilica)? Fiskalni payload to ne nosi, ali stampani racun moze.
 *
 * Ustav §7: salje se iznos, valuta, vrijeme i ID fakture — nikad naziv stavke cjenovnika, dijagnoza
 * ni anamneza (vidi HttpFiscalizationAdapter::fiscalSafeInvoiceFields()).
 */
final class RepublikaSrpskaFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::BosniaSrpska;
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
            // TODO (ovlasteni serviser RS): tacna putanja nije potvrdjena.
            path: '/fiskalni-racun',
            body: [
                'fiscal_module_id' => $deviceId,
                'tax_number' => $taxNumber,
                'operator_id' => $operatorId,
                'business_unit' => $businessUnit,
                'external_document_id' => $fields['invoice_id'],
                'total_amount' => $fields['total_amount'],
                'currency' => $fields['currency'],
                'issued_at' => $fields['issued_at'],
                // TODO (ovlasteni serviser RS): oznaka poreske stope/oslobodjenja u RS nije
                // potvrdjena — dolazi iz konfiguracije, ne iz koda.
                'tax_label' => $settings->required('tax_label'),
            ],
            headers: array_filter(['X-Api-Key' => $settings->optional('api_key')]),
        );

        // TODO (ovlasteni serviser RS): naziv polja u odgovoru NIJE potvrdjen.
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

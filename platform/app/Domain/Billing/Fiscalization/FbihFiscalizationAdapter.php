<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * Fiskalizacija za Federaciju BiH (`ba-fbih`).
 *
 * ======================================================================================
 * NEPOTVRDJEN PROTOKOL — MORA BITI OVJEREN PRIJE PRODUKCIJE
 * ======================================================================================
 * Ovo je INTEGRACIONI SKELET, ne provjerena implementacija FBiH fiskalnog protokola. Tacan
 * protokol, tacni nazivi polja, tacan format iznosa/datuma, obavezna polja, potpisivanje i
 * postupak storniranja MORAJU biti potvrdjeni iz zvanicne dokumentacije Poreske uprave FBiH
 * (Zakon o fiskalnim sistemima FBiH i podzakonski akti) I OVJERENI KOD OVLASTENOG SERVISERA /
 * INTEGRATORA fiskalnih sistema prije bilo kakvog produkcijskog rada. Ne tretiraj nijedno polje
 * ispod kao provjerenu cinjenicu — nijedno nije verifikovano protiv stvarnog uredjaja.
 * (Isti ton i ista namjera kao napomena u config/triage.php: bolje jasan TODO nego lazna
 * sigurnost.)
 *
 * Ono sto je o modelu poznato na nivou arhitekture (i sto oblikuje ovaj adapter): FBiH koristi
 * FISKALNE UREDJAJE / FISKALNE PRINTERE kod obveznika, a ne centralni online servis poreske uprave
 * u realnom vremenu kao Srbija. Racun se stampa i fiskalizuje na uredjaju; prenos podataka poreskoj
 * upravi je periodican (terminalni/GPRS prenos), ne per-racun HTTP poziv na drzavni servis. Zato je
 * `endpoint` ovdje LOKALNI fiskalni servis/uredjaj (npr. middleware ovlastenog servisera na LAN-u
 * biznisa ili lokalni HTTP posrednik uz uredjaj), nikad javni internet endpoint drzave.
 *
 * OTVORENA PITANJA za ovlastenog servisera (svjesno neodgovorena u kodu):
 *  - TODO: Koji je tacan transportni protokol lokalnog uredjaja/middlewarea — HTTP/JSON, XML,
 *    serijski (RS-232/USB) ili proprietarni SDK? Ako uredjaj NE govori HTTP, ovaj adapter ne moze
 *    da radi direktno i treba mu middleware servis; taj middleware onda definise ugovor.
 *  - TODO: Koja su tacna OBAVEZNA polja fiskalnog racuna (IDB/PDV broj obveznika, oznaka poreske
 *    stope, broj operatera, oznaka poslovnog prostora, oznaka uredjaja)?
 *  - TODO: Sta je tacno "broj fiskalnog racuna" koji se trajno cuva (`invoices.fiscal_receipt_number`)
 *    — brojac uredjaja, dnevni broj, ili kombinacija (uredjaj + brojac)?
 *  - TODO: Kako se stornira/ispravlja vec fiskalizovan racun? (Ovaj adapter to NE implementira —
 *    vidi InvoiceAlreadyFiscalizedException.)
 *  - TODO: Koja se oznaka poreske stope/oslobodjenja salje u FBiH za konkretnu djelatnost biznisa?
 *    Vrijednost bira konfiguracija, a MORA je potvrditi ovlasteni serviser; pogresna oznaka je
 *    poreski, ne aplikativni problem.
 *
 * Ustav §7: salje se iznos, valuta, vrijeme i ID fakture. NIKAD naziv stavke cjenovnika, dijagnoza,
 * anamneza ni bilo koji podatak o pacijentu — vidi HttpFiscalizationAdapter::fiscalSafeInvoiceFields().
 */
final class FbihFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::BosniaFbih;
    }

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        $settings = FiscalizationSettings::load($this->jurisdiction());

        // Identifikatori uredjaja i obveznika su OBAVEZNI (fail-closed): racun prijavljen bez njih
        // je ili odbijen na uredjaju ili prijavljen na pogresnog obveznika.
        $deviceId = $settings->required('device_id');
        $taxNumber = $settings->required('tax_number');
        $operatorId = $settings->optional('operator_id');
        $businessUnit = $settings->optional('business_unit');

        $fields = $this->fiscalSafeInvoiceFields($invoice);

        $response = $this->postJson(
            invoice: $invoice,
            settings: $settings,
            // TODO (ovlasteni serviser): tacna putanja lokalnog fiskalnog servisa nije potvrdjena.
            path: '/fiscal/receipts',
            body: [
                'device_id' => $deviceId,
                'tax_number' => $taxNumber,
                'operator_id' => $operatorId,
                'business_unit' => $businessUnit,
                'external_document_id' => $fields['invoice_id'],
                'total_amount' => $fields['total_amount'],
                'currency' => $fields['currency'],
                'issued_at' => $fields['issued_at'],
                // TODO (ovlasteni serviser): oznaka poreske stope / oslobodjenja u FBiH nije
                // potvrdjena — zato dolazi iz konfiguracije, ne iz koda.
                'tax_label' => $settings->required('tax_label'),
            ],
            headers: array_filter(['X-Api-Key' => $settings->optional('api_key')]),
        );

        // TODO (ovlasteni serviser): naziv polja u odgovoru NIJE potvrdjen. Ako se stvarni naziv
        // razlikuje, FiscalizationFailedException::missingResponseField ce to jasno prijaviti
        // umjesto da adapter upise pogresnu vrijednost.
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

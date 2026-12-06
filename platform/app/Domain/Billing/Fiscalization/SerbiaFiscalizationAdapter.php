<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\FiscalPayload;
use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * Fiskalizacija za Srbiju (`rs`) — SUF / ESIR / PFR model.
 *
 * ======================================================================================
 * NEPOTVRDJEN PROTOKOL — MORA BITI OVJEREN PRIJE PRODUKCIJE
 * ======================================================================================
 * Ovo je INTEGRACIONI SKELET po javno poznatom OBLIKU srbijanskog modela, ne provjerena
 * implementacija. Tacne putanje, tacni nazivi polja zahtjeva i odgovora, tacan naziv i semantika
 * bezbjednosnog header-a, tacne oznake poreskih stopa i tacan format iznosa/datuma MORAJU biti
 * potvrdjeni iz ZVANICNE tehnicke dokumentacije Poreske uprave Republike Srbije (SUF / tehnicko
 * uputstvo za ESIR i PFR) i ovjereni u procesu SERTIFIKACIJE ESIR-a kod Poreske uprave prije
 * produkcije. Nijedno polje ispod nije verifikovano protiv stvarnog PFR-a.
 *
 * Zasto je ovo NAJRAZVIJENIJI od cetiri adaptera: Srbija je jedina od cetiri jurisdikcije sa
 * stvarnim ONLINE modelom u realnom vremenu. Oblik modela (na nivou arhitekture, ne polja):
 *
 *   ESIR (nas softver — ovaj adapter je u ulozi ESIR-a) --> PFR --> SUF (Poreska uprava)
 *
 *  - L-PFR (lokalni procesor fiskalnih racuna): radi na lokaciji obveznika, moze fiskalizovati i
 *    bez interneta, kasnije sinhronizuje. Uz njega ide bezbjednosni element (kartica/PIN).
 *  - V-PFR (virtualni PFR): hostuje ga Poreska uprava, zahtijeva vezu u realnom vremenu.
 *  Zato je `pfr_type` konfigurabilan, a `endpoint` je ILI lokalni L-PFR ILI V-PFR URL.
 *
 * Ono sto stvarno vraca PFR i sto ovaj adapter cuva: fiskalni BROJ racuna, POTPIS, i QR/link za
 * VERIFIKACIJU racuna kod Poreske uprave (kupac skenira QR i provjerava racun). Verifikacioni link
 * je jedina od cetiri jurisdikcije gdje ga uopste ima — zato `verification_url`/`verification_qr` i
 * postoje u FiscalPayload allowlisti.
 *
 * OTVORENA PITANJA (svjesno neodgovorena u kodu — pitati Poresku upravu Srbije / sertifikovanog
 * integratora):
 *  - TODO: Tacan naziv bezbjednosnog header-a i njegova semantika. U javnim izvorima se pominju i
 *    'PAC' i 'PAK' za PIN bezbjednosnog elementa; koji je tacan naziv header-a, da li se salje PIN
 *    ili izvedena vrijednost, i da li se uz to zahtijeva klijentski TLS sertifikat — NIJE
 *    potvrdjeno. Ovaj adapter salje konfigurisanu vrijednost pod konfigurisanim nazivom header-a
 *    (`security_header_name`) upravo da pogresna pretpostavka ne bude zakucana u kodu.
 *  - TODO: Tacna verzija i putanja API-ja (npr. /api/v3/invoices) — potvrditi iz tehnickog uputstva
 *    za verziju PFR-a koja se stvarno koristi.
 *  - TODO: Tacne vrijednosti `invoiceType` i `transactionType` (npr. Normal/Sale) i njihove
 *    dozvoljene kombinacije.
 *  - TODO: Tacna oznaka poreske stope za stomatolosku uslugu. Zdravstvene usluge su u Srbiji u
 *    principu PDV-oslobodjene, ali KOJA se oznaka salje i pod kojim uslovom je poresko pitanje —
 *    zato je `vat_label` OBAVEZNA konfiguracija bez default vrijednosti (fail-closed), a ne
 *    pogodjena konstanta.
 *  - TODO: Mapiranje nasih metoda placanja (App\Enums\PaymentMethod: card/cash/bank_transfer/
 *    insurance/wallet) na PFR `paymentType` kodove NIJE implementirano — trenutno se salje jedna
 *    konfigurisana vrijednost (`payment_type`). Ovo je PRIJAVLJENA RUPA: pogresan tip placanja je
 *    netacan fiskalni podatak. Mapiranje mora doci iz tehnickog uputstva.
 *  - TODO: Postupak refundacije/storniranja (transactionType Refund + referentDocumentNumber) nije
 *    implementiran.
 *
 * USTAV §7 — NAJVAZNIJA NAPOMENA OVOG ADAPTERA:
 * Srbijanski fiskalni racun po modelu zahtijeva STAVKE (`items` sa nazivom, kolicinom i cijenom).
 * Naziv stavke cjenovnika u ovom sistemu MOZE nositi klinicki opis (npr. "Endodontsko lijecenje —
 * apikalni parodontitis"), a fiskalni racun ide u drzavni sistem gdje za klinicki podatak NEMA
 * pravne osnove. Zato ovaj adapter salje JEDNU, GENERICKU stavku ("Stomatoloska usluga" iz
 * konfiguracije) sa ukupnim iznosom fakture — nikad naziv stavke cjenovnika, nikad naziv usluge.
 *  - TODO (pravno, ne tehnicki): da li poreski propis zahtijeva itemizaciju po stvarnoj usluzi na
 *    fiskalnom racunu? Ako da, postoji stvaran sukob izmedju poreskog zahtjeva i §7, koji se rjesava
 *    pravnom analizom i eventualno neklinickim nazivima stavki cjenovnika za naplatu — NE tihim
 *    slanjem klinickog naziva u SUF. Do te odluke ostaje genericka stavka.
 */
final class SerbiaFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::Serbia;
    }

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        $settings = FiscalizationSettings::load($this->jurisdiction());

        // Fail-closed obavezni parametri: bez PIB-a i bez bezbjednosnog elementa racun ne moze biti
        // ispravno potpisan ni prijavljen na tacnog obveznika.
        $tin = $settings->required('tin');
        $securityHeaderName = $settings->required('security_header_name');
        $securityHeaderValue = $settings->required('secure_element_pin');
        $vatLabel = $settings->required('vat_label');
        $paymentType = $settings->required('payment_type');
        $cashier = $settings->optional('cashier_id');
        // Genericki naziv stavke — vidi §7 napomenu u docblocku klase.
        $genericItemName = $settings->required('generic_item_name');

        $fields = $this->fiscalSafeInvoiceFields($invoice);

        $response = $this->postJson(
            invoice: $invoice,
            settings: $settings,
            // TODO: verzija/putanja API-ja mora biti potvrdjena iz tehnickog uputstva.
            path: '/api/v3/invoices',
            body: [
                'invoiceType' => $settings->optional('invoice_type') ?? 'Normal',
                'transactionType' => $settings->optional('transaction_type') ?? 'Sale',
                'cashier' => $cashier,
                'buyerId' => null,
                'dateAndTimeOfIssue' => $fields['issued_at'],
                'referentDocumentNumber' => null,
                'payment' => [[
                    'amount' => $fields['total_amount'],
                    'paymentType' => $paymentType,
                ]],
                'items' => [[
                    // §7: genericki naziv, NIKAD naziv stavke cjenovnika.
                    'name' => $genericItemName,
                    'quantity' => 1,
                    'unitPrice' => $fields['total_amount'],
                    'totalAmount' => $fields['total_amount'],
                    'labels' => [$vatLabel],
                ]],
                'options' => [
                    'omitQRCodeGen' => '0',
                    'omitTextualRepresentation' => '0',
                ],
            ],
            headers: [
                // TODO: tacan naziv header-a ('PAC' vs 'PAK' vs nesto trece) i da li se uz njega
                // zahtijeva klijentski TLS sertifikat — nepotvrdjeno, zato konfigurabilno.
                $securityHeaderName => $securityHeaderValue,
                'RequestId' => $invoice->id,
            ],
        );

        // TODO: tacni nazivi polja odgovora moraju biti potvrdjeni. Ako se razlikuju,
        // FiscalizationFailedException::missingResponseField jasno prijavi koje polje fali umjesto
        // da adapter upise pogresan/prazan fiskalni broj.
        $receiptNumber = $this->requiredField($response, 'invoiceNumber', $invoice);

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
                'tin' => $tin,
                'counter' => $this->optionalField($response, 'invoiceCounter'),
                'sdc_datetime' => $this->optionalField($response, 'sdcDateTime'),
                'signature' => $this->optionalField($response, 'signature'),
                'verification_url' => $this->optionalField($response, 'verificationUrl'),
                // Napomena: `verificationQRCode` je po modelu base64 slika i moze biti velika —
                // cuva se jer je dokaz verifikacije za reklamaciju, ali NE nosi klinicki podatak.
                'verification_qr' => $this->optionalField($response, 'verificationQRCode'),
                'journal_reference' => $this->optionalField($response, 'journal'),
                'provider_status' => $this->optionalField($response, 'requestedBy'),
            ]),
        );
    }
}

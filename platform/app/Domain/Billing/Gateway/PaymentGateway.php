<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\Exceptions\GatewayRefundNotSupportedException;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Online placanje ide kroz adapter, ne kroz hardkodovan provajder — isti obrazac kao
 * App\Domain\Billing\FiscalizationAdapter i App\Domain\Directory\Geocoding\GeocoderInterface.
 * Konkretan provajder se bira konfiguracijom (App\Domain\Billing\Gateway\GatewaySelector), nikad
 * `new` pozivom iz servisa.
 *
 * PCI DSS OBIM (najvaznija posljedica ovog interfejsa): svaka implementacija MORA biti
 * hosted/redirect tip integracije. Karticni podaci (PAN, CVV, datum isteka) NIKAD ne prolaze kroz
 * nasu aplikaciju, ne dodiruju nas HTTP sloj, ne ulaze u nas log i ne cuvaju se u nasoj bazi —
 * pacijentov browser ih posalje direktno na hostovanu formu provajdera. Zbog toga initiate() vraca
 * GatewayRedirect (URL + polja forme koja browser POST-uje), a NE nekakav "charge(cardNumber)"
 * poziv. Ta granica je razlika izmedju SAQ A i punog PCI DSS audita i ne smije se prekrsiti
 * dodavanjem metode koja prima kartione podatke (AGENTS.md pravilo 7 i Ustav §7).
 *
 * Sto ovaj interfejs NAMJERNO ne radi:
 *  - ne cuva nista u bazu (to je posao OnlinePaymentService + PaymentService),
 *  - ne cita pacijentov identitet (ime/email dolaze eksplicitno kroz GatewayCustomer, da nijedna
 *    implementacija ne moze tiho procitati sifrovan `patient_identities.contact_enc`),
 *  - ne loguje nista (potpisi/digesti se nikad ne loguju).
 */
interface PaymentGateway
{
    /**
     * Stabilan kratki identifikator provajdera ('monri', 'skrill', 'null') — koristi se kao
     * konfiguracioni kljuc i kao segment callback rute (/webhooks/payments/{gateway}).
     */
    public function identifier(): string;

    /**
     * Kako se placanje kroz ovaj provajder klasifikuje u `payments.method` CHECK-u (db/schema.sql
     * sekcija 09, migracija 0001_01_01_000016). Monri je karticni gateway -> Card; Skrill je
     * digitalni novcanik -> Wallet. Novcanik pod 'card' bio bi netacna finansijska klasifikacija.
     */
    public function paymentMethod(): PaymentMethod;

    /**
     * Priprema (bez ijednog mreznog poziva) podatke potrebne da pacijentov browser bude preusmjeren
     * na hostovanu formu provajdera. `$orderNumber` je NASA referenca placanja, generisana od
     * pozivaoca (OnlinePaymentService) i upisana u `payments.provider_reference` — provajder je
     * vraca u callbacku, sto je jedina veza izmedju callbacka i naseg reda.
     */
    public function initiate(Invoice $invoice, string $orderNumber, GatewayCustomer $customer): GatewayRedirect;

    /**
     * Verifikuje AUTENTICNOST neautentikovanog vanjskog callbacka PRIJE bilo kakve izmjene stanja i
     * tek onda tumaci ishod transakcije. Implementacija ne smije baciti izuzetak na zlonamjeran
     * ulaz — svaki neispravan/nepotpun/nepotpisan callback vraca
     * GatewayCallbackResult::unverified(), sto pozivalac tretira kao "ne mijenjaj nista".
     */
    public function verifyCallback(GatewayCallback $callback): GatewayCallbackResult;

    /**
     * Da li NASA integracija sa ovim provajderom moze izvrsiti refundaciju. False ne znaci nuzno da
     * provajder ne podrzava refundaciju — znaci da je ovdje nema (vidi komentar u konkretnoj
     * klasi), pa refund() baca umjesto da tiho "uspije".
     */
    public function supportsRefund(): bool;

    /**
     * @throws GatewayRefundNotSupportedException Kad supportsRefund() vraca false.
     */
    public function refund(Payment $payment): GatewayRefund;
}

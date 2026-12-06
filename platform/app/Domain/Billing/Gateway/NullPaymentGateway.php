<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\Exceptions\GatewayRefundNotSupportedException;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * No-op gateway — PODRAZUMIJEVAN u nekonfigurisanom okruzenju (lokalno, staging bez kredencijala,
 * testovi). Isti obrazac kao App\Domain\Billing\NullFiscalizationAdapter i
 * App\Domain\Directory\Geocoding\NullGeocoder.
 *
 * Dvije garancije koje ova klasa daje:
 *  1. NIKAD ne pravi mrezni poziv (nema Http facade upotrebe uopste), pa
 *     `Http::preventStrayRequests()` u testovima nema sta da uhvati.
 *  2. verifyCallback() UVIJEK vraca `unverified`. To nije lijenost nego sigurnosna odluka: Null
 *     gateway ne posjeduje nikakvu tajnu, pa ne moze dokazati autenticnost nicega. Da vraca
 *     "approved", svako bi mogao POST-ovati prazan callback na nekonfigurisano okruzenje i naplatiti
 *     fakturu bez placanja — tacno klasa greske koju callback verifikacija postoji da sprijeci.
 *     Posljedica je da placanje pokrenuto kroz Null gateway zauvijek ostaje `pending`, sto je
 *     ispravno stanje za "nema platnog provajdera".
 */
final readonly class NullPaymentGateway implements PaymentGateway
{
    public const string IDENTIFIER = 'null';

    /**
     * Ocigledno-nije-platna adresa. Namjerno relativna i lokalna: cak i ako je neki UI slucajno
     * iskoristi za redirect, ne moze poslati nista van sistema.
     */
    public const string PLACEHOLDER_URL = '/payments/gateway-unavailable';

    public function identifier(): string
    {
        return self::IDENTIFIER;
    }

    public function paymentMethod(): PaymentMethod
    {
        // Neutralna klasifikacija; red koji nastane kroz Null gateway ostaje 'pending' i nikad ne
        // ulazi u finansijski izvjestaj kao naplacen, pa izbor metode ovdje nema posljedicu.
        return PaymentMethod::Card;
    }

    public function initiate(Invoice $invoice, string $orderNumber, GatewayCustomer $customer): GatewayRedirect
    {
        return new GatewayRedirect(
            gateway: self::IDENTIFIER,
            method: GatewayRedirect::METHOD_GET,
            url: self::PLACEHOLDER_URL,
            fields: [],
            providerReference: $orderNumber,
        );
    }

    public function verifyCallback(GatewayCallback $callback): GatewayCallbackResult
    {
        return GatewayCallbackResult::unverified(self::IDENTIFIER);
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    public function refund(Payment $payment): GatewayRefund
    {
        throw GatewayRefundNotSupportedException::forGateway(self::IDENTIFIER);
    }
}

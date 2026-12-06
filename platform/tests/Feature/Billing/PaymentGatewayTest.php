<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\GatewayRefundNotSupportedException;
use App\Domain\Billing\Exceptions\UnknownPaymentGatewayException;
use App\Domain\Billing\Gateway\GatewayCallback;
use App\Domain\Billing\Gateway\GatewayCallbackOutcome;
use App\Domain\Billing\Gateway\GatewayCustomer;
use App\Domain\Billing\Gateway\GatewaySelector;
use App\Domain\Billing\Gateway\MonriGateway;
use App\Domain\Billing\Gateway\NullPaymentGateway;
use App\Domain\Billing\Gateway\OnlinePaymentService;
use App\Domain\Billing\Gateway\SkrillGateway;
use App\Domain\Billing\PaymentService;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\PaymentCallbackController;
use App\Models\Invoice;
use App\Models\PatientIdentity;
use App\Models\Payment;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Online placanje: Monri (podrazumijevani, karticni) i Skrill (rezervni, novcanik).
 *
 * Sigurnosno srce ovih testova je callback: on je NEAUTENTIKOVAN vanjski zahtjev, pa se testira da
 * (1) neispravan potpis ne mijenja nista, (2) ispravan potpis naplacuje, (3) isti callback dva puta
 * ne duplira naplatu, (4) autentican callback za nepostojecu referencu odgovara IDENTICNO kao
 * uspjesna naplata (bez orakula postojanja fakture).
 *
 * `Http::preventStrayRequests()` je aktivan u SVIM testovima ove klase: obje integracije su
 * form/redirect tipa i ne smiju napraviti nijedan izlazni HTTP poziv. Da neka gateway klasa ikad
 * pocne zvati mrezu, svaki test ovdje bi pukao.
 */
final class PaymentGatewayTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private const string MONRI_TOKEN = 'test-authenticity-token';

    private const string MONRI_KEY = 'test-merchant-key';

    private const string SKRILL_MERCHANT_ID = '123456789';

    private const string SKRILL_SECRET = 'test-secret-word';

    private const string CALLBACK_BASE = 'https://app.dentalhub.test/webhooks/payments';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        Config::set('payments', $this->paymentsConfig());

        // Ruta se NAMJERNO ne registruje u routes/* (van dosega ovog posla) — ovdje se registruje
        // samo za trajanje testa, u tacno onom obliku koji je predlozen za routes/api.php. Bez
        // "web" grupe: callback je vanjski POST bez CSRF tokena i sesije.
        Route::post('/webhooks/payments/{gateway}', PaymentCallbackController::class);
    }

    // ---------------------------------------------------------------------------------------------
    // 1. Monri digest zahtjeva
    // ---------------------------------------------------------------------------------------------

    public function test_monri_initiate_signs_form_with_expected_sha512_digest(): void
    {
        $invoice = $this->makeInvoice('100.00', 'BAM');

        $redirect = $this->monriGateway()->initiate(
            $invoice,
            'ORDER-1',
            new GatewayCustomer('Test Pacijent', 'pacijent@example.test'),
        );

        // Ocekivani digest je izracunat NEZAVISNO od implementacije: plaintext je rucno sastavljen
        // iz poznatih literala (merchant key + order number + iznos u MINOR UNITIMA + valuta), ne
        // preuzet iz MonriGateway-a. 100.00 BAM -> "10000".
        $expectedDigest = hash('sha512', 'test-merchant-keyORDER-110000BAM');

        $this->assertSame($expectedDigest, $redirect->fields['digest']);
        $this->assertSame('10000', $redirect->fields['amount']);
        $this->assertSame('BAM', $redirect->fields['currency']);
        $this->assertSame('ORDER-1', $redirect->fields['order_number']);
        $this->assertSame(self::MONRI_TOKEN, $redirect->fields['authenticity_token']);
        $this->assertSame(MonriGateway::TEST_FORM_URL, $redirect->url);
        $this->assertSame('POST', $redirect->method);
        $this->assertSame('ORDER-1', $redirect->providerReference);

        // Callback URL nosi ime provajdera kao zadnji segment — isti oblik kao ruta koja ga prima.
        $this->assertSame(self::CALLBACK_BASE.'/monri', $redirect->fields['callback_url']);

        // Karticni podaci nikad ne prolaze kroz nasu aplikaciju (PCI SAQ A): forma nosi samo
        // referencu, iznos, valutu, URL-ove i potpis — nijedno polje za PAN/CVV/datum isteka.
        foreach (['pan', 'cc_number', 'card_number', 'cvv', 'cvc', 'expiry_date'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $redirect->fields);
        }
    }

    /**
     * Konformansa sa ZVANICNIM primjerom iz Monri dokumentacije ("How to calculate digest"):
     * key "2345klj", order_number "abcdef", amount "54321" (minor uniti = 543.21), currency "EUR" ->
     * plaintext "2345kljabcdef54321EUR".
     *
     * Ovaj test provjerava upravo ono sto je moglo biti pogresno shvaceno iz dokumentacije:
     * REDOSLIJED konkatenacije i to da iznos ide u MINOR UNITIMA (543.21 -> "54321"), a ne
     * decimalno. Ocekivani plaintext je sastavljen rucno iz dokumentovanog primjera, nezavisno od
     * MonriGateway koda.
     *
     * Zvanicna dokumentacija navodi i konkretnu heksadecimalnu vrijednost digesta za ovaj primjer;
     * ona NIJE ovdje zakucana jer nije mogla biti verifikovana u okruzenju u kojem je test pisan
     * (bez pokretanja PHP-a), a pogresno prepisana konstanta bi dala crven test koji lazno tvrdi da
     * je implementacija losa. TODO(monri-docs): pri prvom pustanju uporediti izlaz ovog testa sa
     * vrijednoscu iz docs.monri.com i onda je zakucati kao dodatnu asertaciju.
     */
    public function test_monri_digest_follows_vendor_documented_example(): void
    {
        $invoice = $this->makeInvoice('543.21', 'EUR');

        $gateway = new MonriGateway(
            authenticityToken: 'irrelevant-for-digest',
            merchantKey: '2345klj',
            formUrl: MonriGateway::TEST_FORM_URL,
            successUrl: 'https://example.test/ok',
            cancelUrl: 'https://example.test/cancel',
            callbackUrl: self::CALLBACK_BASE.'/monri',
        );

        $redirect = $gateway->initiate($invoice, 'abcdef', new GatewayCustomer('Test Pacijent'));

        $this->assertSame('54321', $redirect->fields['amount']);
        $this->assertSame(hash('sha512', '2345kljabcdef54321EUR'), $redirect->fields['digest']);

        // sha512 heksadecimalno, malim slovima — 128 znakova. Da implementacija ikad prebaci na
        // sha256 ili base64, ovo pukne.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{128}$/', $redirect->fields['digest']);
    }

    // ---------------------------------------------------------------------------------------------
    // 2-4. Monri callback: neispravan potpis, ispravan potpis, idempotentnost
    // ---------------------------------------------------------------------------------------------

    public function test_monri_callback_with_invalid_digest_is_rejected_and_payment_stays_pending(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');
        $reference = $this->referenceOf($payment);
        $body = $this->monriCallbackBody($reference, 10000, 'BAM');

        // Ispravna duzina i oblik (128 hex znakova), pogresna vrijednost — dokazuje da se odbija na
        // osnovu POREDJENJA potpisa, ne na osnovu formata.
        $response = $this->postRawCallback('monri', $body, 'WP3-callback '.str_repeat('0', 128));

        $response->assertStatus(400);
        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
        $this->assertNull($this->reload($payment)->paid_at);
    }

    public function test_monri_callback_without_authorization_header_is_rejected(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');
        $body = $this->monriCallbackBody($this->referenceOf($payment), 10000, 'BAM');

        // Bez zaglavlja nema ni sta da se verifikuje — tijelo se ne smije ni procitati.
        $this->postRawCallback('monri', $body, null)->assertStatus(400);

        // Ispravan digest u POGRESNOJ shemi je takodje odbijen (fail-closed).
        $this->postRawCallback('monri', $body, hash('sha512', self::MONRI_KEY.$body))->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
    }

    public function test_monri_callback_with_valid_digest_completes_payment(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');

        $this->assertSame(PaymentMethod::Card, $payment->method);

        $body = $this->monriCallbackBody($this->referenceOf($payment), 10000, 'BAM');

        $this->postMonriCallback($body)->assertOk();

        $completed = $this->reload($payment);
        $this->assertSame(PaymentStatus::Completed, $completed->status);
        $this->assertNotNull($completed->paid_at);
    }

    public function test_monri_callback_accepts_signature_from_duplicated_http_authorization_header(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');
        $body = $this->monriCallbackBody($this->referenceOf($payment), 10000, 'BAM');

        // Monri duplira potpis u zaglavlje `http_authorization` jer neki CGI/FastCGI setupi ne
        // propuste `Authorization` do aplikacije. Symfony ga vidi kao `http-authorization` (podvlaka
        // -> crtica), pa bez normalizacije imena u GatewayCallback autentican callback bi bio odbijen
        // i naplata bi tiho stala u produkciji na takvom serveru.
        $response = $this->call(
            'POST',
            '/webhooks/payments/monri',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_HTTP_AUTHORIZATION' => 'WP3-callback '.hash('sha512', self::MONRI_KEY.$body),
            ],
            $body,
        );

        $response->assertOk();
        $this->assertSame(PaymentStatus::Completed, $this->reload($payment)->status);
    }

    public function test_monri_callback_declined_transaction_marks_payment_failed(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');

        $body = $this->monriCallbackBody(
            $this->referenceOf($payment),
            10000,
            'BAM',
            status: 'declined',
            responseCode: '1005',
        );

        $this->postMonriCallback($body)->assertOk();

        $this->assertSame(PaymentStatus::Failed, $this->reload($payment)->status);
    }

    public function test_same_monri_callback_twice_does_not_duplicate_the_charge(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');
        $reference = $this->referenceOf($payment);
        $body = $this->monriCallbackBody($reference, 10000, 'BAM');

        $this->postMonriCallback($body)->assertOk();
        $firstPaidAt = $this->reload($payment)->paid_at;

        // Provajderi ponavljaju callback dok ne dobiju 200 — drugi identican poziv ne smije ni
        // promijeniti stanje, ni pomjeriti paid_at, ni napraviti novi red, ni puknuti na
        // ALLOWED_TRANSITIONS ('completed' -> 'completed' nije dozvoljena tranzicija).
        $this->postMonriCallback($body)->assertOk();

        $reloaded = $this->reload($payment);
        $secondPaidAt = $reloaded->paid_at;

        $this->assertSame(PaymentStatus::Completed, $reloaded->status);
        $this->assertNotNull($firstPaidAt);
        $this->assertNotNull($secondPaidAt);
        $this->assertSame($firstPaidAt->toIso8601String(), $secondPaidAt->toIso8601String());

        $this->assertSame(1, Payment::withoutTenantScope()->where('provider_reference', $reference)->count());
    }

    public function test_monri_callback_with_mismatched_amount_does_not_complete_payment(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');

        // Potpis je ispravan (racunat nad ovim tijelom), ali iznos ne odgovara nasem `pending` redu.
        $body = $this->monriCallbackBody($this->referenceOf($payment), 1, 'BAM');

        $this->postMonriCallback($body)->assertOk();

        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
    }

    public function test_authentic_callback_for_unknown_reference_answers_exactly_like_success(): void
    {
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');

        $successBody = $this->monriCallbackBody($this->referenceOf($payment), 10000, 'BAM');
        $unknownBody = $this->monriCallbackBody('00000000-0000-4000-8000-000000000000', 10000, 'BAM');

        $success = $this->postMonriCallback($successBody);
        $unknown = $this->postMonriCallback($unknownBody);

        // Bez orakula postojanja: status i tijelo su identicni, pa napadac sa valjanom tajnom (ili
        // onaj koji samo posmatra odgovore) ne moze nabrajati koje reference/fakture postoje.
        $success->assertStatus(200)->assertContent('');
        $unknown->assertStatus(200)->assertContent('');

        // ...a da odgovori nisu identicni "zato sto se nista nije desilo": prvi je stvarno naplatio.
        $this->assertSame(PaymentStatus::Completed, $this->reload($payment)->status);
    }

    // ---------------------------------------------------------------------------------------------
    // 5. Skrill md5sig: neispravan potpis, ispravan potpis, idempotentnost
    // ---------------------------------------------------------------------------------------------

    public function test_skrill_callback_with_invalid_md5sig_is_rejected_and_payment_stays_pending(): void
    {
        $payment = $this->pendingPayment('skrill', '100.00', 'BAM');

        $params = $this->skrillCallbackParams($this->referenceOf($payment), '100.00', 'BAM');
        $params['md5sig'] = strtoupper(md5('ne-valja'));

        $this->post('/webhooks/payments/skrill', $params)->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
    }

    public function test_skrill_callback_with_valid_md5sig_completes_payment(): void
    {
        $payment = $this->pendingPayment('skrill', '100.00', 'BAM');

        // Skrill je digitalni novcanik — 'wallet', nikad 'card' (migracija 0001_01_01_000016).
        $this->assertSame(PaymentMethod::Wallet, $payment->method);

        $this->post('/webhooks/payments/skrill', $this->signedSkrillParams($this->referenceOf($payment)))
            ->assertOk();

        $completed = $this->reload($payment);
        $this->assertSame(PaymentStatus::Completed, $completed->status);
        $this->assertNotNull($completed->paid_at);
    }

    public function test_same_skrill_callback_twice_does_not_duplicate_the_charge(): void
    {
        $payment = $this->pendingPayment('skrill', '100.00', 'BAM');
        $reference = $this->referenceOf($payment);
        $params = $this->signedSkrillParams($reference);

        $this->post('/webhooks/payments/skrill', $params)->assertOk();
        $firstPaidAt = $this->reload($payment)->paid_at;

        $this->post('/webhooks/payments/skrill', $params)->assertOk();

        $reloaded = $this->reload($payment);
        $secondPaidAt = $reloaded->paid_at;

        $this->assertSame(PaymentStatus::Completed, $reloaded->status);
        $this->assertNotNull($firstPaidAt);
        $this->assertNotNull($secondPaidAt);
        $this->assertSame($firstPaidAt->toIso8601String(), $secondPaidAt->toIso8601String());

        $this->assertSame(1, Payment::withoutTenantScope()->where('provider_reference', $reference)->count());
    }

    public function test_skrill_pending_status_leaves_payment_pending(): void
    {
        $payment = $this->pendingPayment('skrill', '100.00', 'BAM');

        // status "0" = u obradi; Skrill kasnije posalje novi callback. Ni uspjeh ni neuspjeh.
        $params = $this->skrillCallbackParams($this->referenceOf($payment), '100.00', 'BAM', '0');
        $params['md5sig'] = $this->skrillSignature($this->referenceOf($payment), '100.00', 'BAM', '0');

        $this->post('/webhooks/payments/skrill', $params)->assertOk();

        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
    }

    public function test_skrill_callback_for_foreign_merchant_id_is_rejected(): void
    {
        $payment = $this->pendingPayment('skrill', '100.00', 'BAM');
        $reference = $this->referenceOf($payment);

        // Potpis je interno konzistentan sa TUDJIM merchant id-em, ali nas nalog nije taj.
        $foreignId = '999999999';
        $params = $this->skrillCallbackParams($reference, '100.00', 'BAM');
        $params['merchant_id'] = $foreignId;
        $params['md5sig'] = strtoupper(md5(
            $foreignId.$reference.strtoupper(md5(self::SKRILL_SECRET)).'100.00'.'BAM'.'2'
        ));

        $this->post('/webhooks/payments/skrill', $params)->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->reload($payment)->status);
    }

    // ---------------------------------------------------------------------------------------------
    // 6. Selektor: monri po defaultu, skrill kad je monri onemogucen
    // ---------------------------------------------------------------------------------------------

    public function test_selector_prefers_monri_and_falls_back_to_skrill_then_null(): void
    {
        $monri = (new GatewaySelector($this->paymentsConfig()))->default();
        $this->assertInstanceOf(MonriGateway::class, $monri);
        $this->assertSame(PaymentMethod::Card, $monri->paymentMethod());

        $skrill = (new GatewaySelector($this->paymentsConfig(monriEnabled: false)))->default();
        $this->assertInstanceOf(SkrillGateway::class, $skrill);
        $this->assertSame(PaymentMethod::Wallet, $skrill->paymentMethod());

        $none = (new GatewaySelector($this->paymentsConfig(monriEnabled: false, skrillEnabled: false)))->default();
        $this->assertInstanceOf(NullPaymentGateway::class, $none);
    }

    public function test_selector_treats_enabled_gateway_without_credentials_as_unusable(): void
    {
        // Ukljucen, ali bez tajne kojom se verifikuje potpis — konfiguraciona greska koja se hvata
        // ovdje, a ne u trenutku placanja.
        $selector = new GatewaySelector($this->paymentsConfig(monriMerchantKey: ''));

        $this->assertFalse($selector->isUsable('monri'));
        $this->assertInstanceOf(SkrillGateway::class, $selector->default());
    }

    public function test_selector_requires_callback_base_url(): void
    {
        // Bez callback URL-a placanje bi se moglo pokrenuti ali nikad potvrditi — pacijent plati,
        // faktura ostane neplacena. Zato je to "nije konfigurisan", ne "radi djelimicno".
        $selector = new GatewaySelector($this->paymentsConfig(callbackBase: ''));

        $this->assertFalse($selector->isUsable('monri'));
        $this->assertFalse($selector->isUsable('skrill'));
        $this->assertInstanceOf(NullPaymentGateway::class, $selector->default());
    }

    public function test_selector_rejects_unknown_gateway_name(): void
    {
        $this->expectException(UnknownPaymentGatewayException::class);

        (new GatewaySelector($this->paymentsConfig()))->resolve('wspay');
    }

    public function test_refund_is_not_silently_accepted_by_either_gateway(): void
    {
        // "Nije uspjelo" i "nije ni pokusano" su razlicita stanja: tiho accepted:false omogucilo bi
        // prelaz u 'refunded' bez ijednog vracenog feninga (vidi TODO u refund() metodama).
        $payment = $this->pendingPayment('monri', '100.00', 'BAM');

        $this->assertFalse($this->monriGateway()->supportsRefund());
        $this->assertFalse($this->skrillGateway()->supportsRefund());

        $this->expectException(GatewayRefundNotSupportedException::class);

        $this->monriGateway()->refund($payment);
    }

    // ---------------------------------------------------------------------------------------------
    // 7. Bez konfiguracije nema stvarnog poziva
    // ---------------------------------------------------------------------------------------------

    public function test_without_configuration_nothing_touches_the_network(): void
    {
        // Http::preventStrayRequests() iz setUp() je jedina asertacija koja je ovdje potrebna: svaki
        // izlazni HTTP poziv bi bacio izuzetak. Ovaj test prolazi kroz cijeli tok (selektor ->
        // initiate -> verifyCallback) za sva tri provajdera i dokazuje da nijedan ne dodiruje mrezu.
        $invoice = $this->makeInvoice('50.00', 'BAM');
        $customer = new GatewayCustomer('Test Pacijent');

        $nullGateway = (new GatewaySelector([]))->default();
        $this->assertInstanceOf(NullPaymentGateway::class, $nullGateway);

        $redirect = $nullGateway->initiate($invoice, 'ORDER-NULL', $customer);
        $this->assertSame(NullPaymentGateway::PLACEHOLDER_URL, $redirect->url);
        $this->assertSame([], $redirect->fields);

        // Null gateway ne posjeduje nikakvu tajnu, pa ne moze dokazati autenticnost nicega —
        // "approved" callback na nekonfigurisanom okruzenju mora ostati neverifikovan.
        $this->assertSame(
            GatewayCallbackOutcome::Unverified,
            $nullGateway->verifyCallback(new GatewayCallback(['status' => '2']))->outcome,
        );

        // Rezultat se PROVJERAVA, ne samo poziva: gola linija poziva ne bi razlikovala "izracunao
        // formu za hostovanu stranicu provajdera" od "vratio bilo sta". Da je initiate() ikad pocelo
        // zvati mrezu, Http::preventStrayRequests() iz setUp() bi ovo oborio.
        $monriRedirect = $this->monriGateway()->initiate($invoice, 'ORDER-M', $customer);

        $this->assertSame(MonriGateway::TEST_FORM_URL, $monriRedirect->url);
        $this->assertSame('ORDER-M', $monriRedirect->providerReference);
        $this->assertSame('ORDER-M', $monriRedirect->fields['order_number'] ?? null);

        $skrillRedirect = $this->skrillGateway()->initiate($invoice, 'ORDER-S', $customer);

        $this->assertSame(SkrillGateway::CHECKOUT_URL, $skrillRedirect->url);
        $this->assertSame('ORDER-S', $skrillRedirect->providerReference);
        $this->assertSame('ORDER-S', $skrillRedirect->fields['transaction_id'] ?? null);
    }

    // ---------------------------------------------------------------------------------------------
    // Pomocne metode
    // ---------------------------------------------------------------------------------------------

    /**
     * Konfiguracija se sastavlja kroz parametre (a ne izmjenom ugnijezdenih kljuceva nakon
     * konstrukcije) da svaki test jasno kaze KOJA jedna stvar u njoj nije u redu.
     *
     * @return array<string, mixed>
     */
    private function paymentsConfig(
        bool $monriEnabled = true,
        bool $skrillEnabled = true,
        string $monriMerchantKey = self::MONRI_KEY,
        string $callbackBase = self::CALLBACK_BASE,
    ): array {
        return [
            'default' => 'monri',
            'fallback' => 'skrill',
            'brand_name' => 'DentalHub',
            'urls' => [
                'success' => 'https://app.dentalhub.test/payments/success',
                'cancel' => 'https://app.dentalhub.test/payments/cancel',
                'callback_base' => $callbackBase,
            ],
            'gateways' => [
                'monri' => [
                    'enabled' => $monriEnabled,
                    'authenticity_token' => self::MONRI_TOKEN,
                    'merchant_key' => $monriMerchantKey,
                    'form_url' => MonriGateway::TEST_FORM_URL,
                    'language' => 'bs',
                    'transaction_type' => 'purchase',
                ],
                'skrill' => [
                    'enabled' => $skrillEnabled,
                    'pay_to_email' => 'billing@dentalhub.test',
                    'merchant_id' => self::SKRILL_MERCHANT_ID,
                    'secret_word' => self::SKRILL_SECRET,
                    'checkout_url' => SkrillGateway::CHECKOUT_URL,
                    'language' => 'EN',
                ],
            ],
        ];
    }

    private function monriGateway(): MonriGateway
    {
        $gateway = (new GatewaySelector($this->paymentsConfig()))->resolve('monri');
        $this->assertInstanceOf(MonriGateway::class, $gateway);

        return $gateway;
    }

    private function skrillGateway(): SkrillGateway
    {
        $gateway = (new GatewaySelector($this->paymentsConfig()))->resolve('skrill');
        $this->assertInstanceOf(SkrillGateway::class, $gateway);

        return $gateway;
    }

    private function makeInvoice(string $totalAmount, string $currency): Invoice
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        return Invoice::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'status' => InvoiceStatus::Issued,
            'total_amount' => $totalAmount,
            'currency' => $currency,
            'issued_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Pokrece placanje kroz OnlinePaymentService (isti put kojim ide produkcija) i vraca upisan
     * `pending` red — tako testovi callbacka polaze od stvarnog stanja, ne od rucno sastavljenog reda.
     */
    private function pendingPayment(string $gateway, string $totalAmount, string $currency): Payment
    {
        $invoice = $this->makeInvoice($totalAmount, $currency);

        $redirect = $this->onlinePayments()->initiate($invoice, new GatewayCustomer('Test Pacijent'), $gateway);

        $payment = Payment::withoutTenantScope()
            ->where('provider_reference', $redirect->providerReference)
            ->first();

        $this->assertInstanceOf(Payment::class, $payment);
        $this->assertSame(PaymentStatus::Pending, $payment->status);

        return $payment;
    }

    private function onlinePayments(): OnlinePaymentService
    {
        return new OnlinePaymentService(
            new PaymentService,
            new GatewaySelector($this->paymentsConfig()),
            app(TenantContext::class),
        );
    }

    private function referenceOf(Payment $payment): string
    {
        $reference = $payment->provider_reference;
        $this->assertIsString($reference);

        return $reference;
    }

    private function reload(Payment $payment): Payment
    {
        $reloaded = Payment::withoutTenantScope()->where('id', $payment->id)->first();
        $this->assertInstanceOf(Payment::class, $reloaded);

        return $reloaded;
    }

    /**
     * Tijelo Monri callbacka kao SIROV JSON string — bajt-tacno onako kako ide u digest, jer Monri
     * potpisuje cijelo tijelo, ne pojedina polja.
     */
    private function monriCallbackBody(
        string $orderNumber,
        int $amountMinorUnits,
        string $currency,
        string $status = 'approved',
        string $responseCode = '0000',
    ): string {
        // JSON_THROW_ON_ERROR: json_encode ovdje nikad ne vraca false, pa nema sta ni provjeravati —
        // neuspjeh serijalizacije obara test izuzetkom, sto je jasnije od asertacije nad tipom.
        return json_encode([
            'id' => 'monri-txn-1',
            'order_number' => $orderNumber,
            'amount' => $amountMinorUnits,
            'currency' => $currency,
            'status' => $status,
            'response_code' => $responseCode,
            'response_message' => $status,
            'approval_code' => '123456',
            'transaction_type' => 'purchase',
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Potpisan Monri callback. Formula (sha512 nad merchant key + SIROVIM tijelom) je ovdje nuzno
     * ista kao u implementaciji — bez nje se valjan potpis ne moze ni proizvesti. Nezavisna
     * verifikacija formule digesta ZAHTJEVA je u test_monri_digest_follows_vendor_documented_example.
     *
     * @return TestResponse<HttpFoundationResponse>
     */
    private function postMonriCallback(string $body): TestResponse
    {
        return $this->postRawCallback('monri', $body, 'WP3-callback '.hash('sha512', self::MONRI_KEY.$body));
    }

    /**
     * Sirov POST: tijelo se predaje bajt u bajt (ne kroz json_encode Laravel helpera), jer Monri
     * potpisuje tacno te bajtove — svaka reserijalizacija bi promijenila digest.
     *
     * @return TestResponse<HttpFoundationResponse>
     */
    private function postRawCallback(string $gateway, string $rawBody, ?string $authorization): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }

        return $this->call('POST', '/webhooks/payments/'.$gateway, [], [], [], $server, $rawBody);
    }

    /**
     * @return array<string, string>
     */
    private function skrillCallbackParams(
        string $transactionId,
        string $mbAmount,
        string $mbCurrency,
        string $status = '2',
    ): array {
        return [
            'merchant_id' => self::SKRILL_MERCHANT_ID,
            'transaction_id' => $transactionId,
            'mb_transaction_id' => '1122334455',
            'mb_amount' => $mbAmount,
            'mb_currency' => $mbCurrency,
            'amount' => $mbAmount,
            'currency' => $mbCurrency,
            'status' => $status,
            'md5sig' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function signedSkrillParams(string $transactionId): array
    {
        $params = $this->skrillCallbackParams($transactionId, '100.00', 'BAM');
        $params['md5sig'] = $this->skrillSignature($transactionId, '100.00', 'BAM', '2');

        return $params;
    }

    /**
     * upper(md5(merchant_id + transaction_id + upper(md5(secret word)) + mb_amount + mb_currency +
     * status)) — sastavljeno rucno iz zvanicno dokumentovanog redoslijeda polja, ne preuzeto iz
     * SkrillGateway-a.
     */
    private function skrillSignature(string $transactionId, string $mbAmount, string $mbCurrency, string $status): string
    {
        return strtoupper(md5(
            self::SKRILL_MERCHANT_ID.$transactionId.strtoupper(md5(self::SKRILL_SECRET))
            .$mbAmount.$mbCurrency.$status
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\Exceptions\GatewayRefundNotSupportedException;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Skrill Quick Checkout — REZERVNI (backup) provajder, digitalni novcanik. Aktivira se
 * konfiguracijom kad je Monri onemogucen ili nedostupan (vidi GatewaySelector), nikad hardkodovanom
 * odlukom u kodu.
 *
 * Klasifikacija: PaymentMethod::Wallet, NE Card (migracija 0001_01_01_000016 dodala je 'wallet' u
 * `payments.method` CHECK upravo zbog ovoga). Skrill placanje moze biti finansirano karticom, ali
 * mi ne vidimo taj sloj — za nas je to novcanik, i biljezenje pod 'card' bi bila netacna finansijska
 * klasifikacija u izvjestaju.
 *
 * PCI DSS OBIM: kao i Monri, redirect/hosted integracija — pacijent unosi podatke na
 * `https://pay.skrill.com`, nas server ne vidi nijedan platni instrument.
 *
 * ASIMETRIJA POTPISA (bitna razlika prema Monriju):
 *  - ZAHTJEV Quick Checkout-a NIJE potpisan. Skrill ne definise digest nad poljima forme, pa se
 *    iznos tehnicki moze izmijeniti u browseru prije predaje forme. To NIJE nase propusteno polje
 *    nego svojstvo protokola, i zato je provjera iznosa u OnlinePaymentService::settle() (poredjenje
 *    POTPISANOG iznosa iz callbacka sa iznosom naseg `pending` reda) obavezna, ne opciona.
 *  - CALLBACK (`status_url`, Skrill ga zove IPN) JE potpisan: `md5sig` = upper(md5(
 *    merchant_id + transaction_id + upper(md5(secret_word)) + mb_amount + mb_currency + status)).
 *
 * Ova klasa NIKAD ne pravi izlazni HTTP poziv — Quick Checkout je cista redirect forma.
 */
final readonly class SkrillGateway implements PaymentGateway
{
    public const string IDENTIFIER = 'skrill';

    public const string CHECKOUT_URL = 'https://pay.skrill.com';

    /**
     * `status` vrijednosti iz Skrill IPN-a. Samo "2" je stvarno naplaceno; "0" je jos u obradi i
     * dobija novi callback kasnije. Negativne vrijednosti su konacan neuspjeh.
     */
    private const string STATUS_PROCESSED = '2';

    private const string STATUS_PENDING = '0';

    public function __construct(
        private string $payToEmail,
        private string $merchantId,
        private string $secretWord,
        private string $checkoutUrl,
        private string $successUrl,
        private string $cancelUrl,
        private string $callbackUrl,
        private string $language = 'EN',
        private string $recipientDescription = 'NađiTermin',
    ) {}

    public function identifier(): string
    {
        return self::IDENTIFIER;
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::Wallet;
    }

    public function initiate(Invoice $invoice, string $orderNumber, GatewayCustomer $customer): GatewayRedirect
    {
        $fields = [
            'pay_to_email' => $this->payToEmail,
            'transaction_id' => $orderNumber,
            // Skrill trazi decimalni iznos (ne minor unite, za razliku od Monrija) — `total_amount`
            // je vec decimal(.., 2) cast, pa se salje kakav je.
            'amount' => $invoice->total_amount,
            'currency' => $invoice->currency,
            'language' => $this->language,
            'recipient_description' => $this->recipientDescription,
            'return_url' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
            'status_url' => $this->callbackUrl,
            // Prikazano platiocu na Skrill stranici. Samo referenca placanja, nista klinicko.
            'detail1_description' => 'Referenca:',
            'detail1_text' => $orderNumber,
        ];

        if ($customer->email !== null && $customer->email !== '') {
            // Predpopunjava Skrill nalog platioca; nije obavezno i ne utice na verifikaciju.
            $fields['pay_from_email'] = $customer->email;
        }

        return new GatewayRedirect(
            gateway: self::IDENTIFIER,
            method: GatewayRedirect::METHOD_POST,
            url: $this->checkoutUrl,
            fields: $fields,
            providerReference: $orderNumber,
        );
    }

    public function verifyCallback(GatewayCallback $callback): GatewayCallbackResult
    {
        // Skrill IPN je `application/x-www-form-urlencoded` i potpisuje POLJA (ne sirovo tijelo kao
        // Monri), pa je citanje iz $callback->params ispravno: potpisujemo i citamo iste vrijednosti.
        $merchantId = $callback->param('merchant_id');
        $transactionId = $callback->param('transaction_id');
        $mbAmount = $callback->param('mb_amount');
        $mbCurrency = $callback->param('mb_currency');
        $status = $callback->param('status');
        $signature = $callback->param('md5sig');

        if ($merchantId === null || $transactionId === null || $mbAmount === null
            || $mbCurrency === null || $status === null || $signature === null) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        // Provjera identiteta trgovca prije potpisa: digest se racuna sa KONFIGURISANIM merchant
        // id-em, pa callback za tudji nalog ne moze proci. Ovdje je obicno poredjenje namjerno —
        // merchant id nije tajna, pa nema sta da se procuri kroz vrijeme izvrsavanja.
        if ($merchantId !== $this->merchantId) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        $expectedSignature = $this->expectedSignature($transactionId, $mbAmount, $mbCurrency, $status);

        // hash_equals, nikad `===`: konstantno vrijeme (vidi istu napomenu u MonriGateway).
        // strtoupper nad primljenim potpisom je samo normalizacija heksadecimalnog zapisa i ne
        // zavisi od tajne, pa ne uvodi timing kanal.
        if (! hash_equals($expectedSignature, strtoupper($signature))) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        if ($status === self::STATUS_PENDING) {
            return GatewayCallbackResult::pending(self::IDENTIFIER, $transactionId);
        }

        if ($status !== self::STATUS_PROCESSED) {
            // -1 otkazano, -2 neuspjelo, -3 chargeback. Sva tri su konacan neuspjeh za ovaj pokusaj.
            return GatewayCallbackResult::declined(self::IDENTIFIER, $transactionId);
        }

        return GatewayCallbackResult::approved(
            gateway: self::IDENTIFIER,
            providerReference: $transactionId,
            // mb_amount/mb_currency su iznos i valuta TRGOVACKOG racuna — jedini iznos koji je
            // POTPISAN (`amount`/`currency` iz originalnog zahtjeva Skrill takodje posalje, ali ih
            // md5sig NE pokriva, pa se na njih ne smije osloniti pri odluci o naplati).
            amount: bcadd(is_numeric($mbAmount) ? $mbAmount : '0', '0', 2),
            currency: strtoupper($mbCurrency),
        );
    }

    public function supportsRefund(): bool
    {
        // Skrill podrzava refundaciju kroz Automated Payments Interface, ali to je zaseban proizvod
        // sa zasebnom tajnom (API/MQI password) i drugacijim dvokoracnim protokolom — nije
        // implementirano, vidi TODO u refund().
        return false;
    }

    public function refund(Payment $payment): GatewayRefund
    {
        /*
         * TODO(skrill-docs): implementirati refundaciju preko Skrill Automated Payments Interface
         * (API/MQI). Tacna pitanja koja treba potvrditi iz zvanicne dokumentacije
         * (Skrill_Automated_Payments_Interface_Guide.pdf):
         *   1. Tacan endpoint i naziv akcije za refundaciju (`https://www.skrill.com/app/refund.pl`,
         *      `action=prepare` -> `action=refund`?) i da li je to isti dvokoracni prepare/execute
         *      obrazac kao kod isplate (payout).
         *   2. Koja se tajna koristi: API/MQI password (sha256 hex, mala slova) — a NE `secret word`
         *      koji sluzi samo za md5sig verifikaciju IPN-a. Ove dvije tajne se ne smiju zamijeniti.
         *   3. Da li se refundacija referencira preko `transaction_id` (nase reference) ili preko
         *      Skrill-ovog `mb_transaction_id`, i da li je parcijalna refundacija dozvoljena.
         *   4. Da li i refund odgovor/IPN nosi `md5sig` i po kojoj formuli se verifikuje.
         *
         * Napomena: API/MQI zahtijeva i whitelistanje IP adresa na Skrill nalogu, sto je operativni
         * korak (DEPLOYMENT.md), ne kod.
         */
        throw GatewayRefundNotSupportedException::forGateway(self::IDENTIFIER);
    }

    /**
     * upper(md5(merchant_id + transaction_id + upper(md5(secret_word)) + mb_amount + mb_currency + status)).
     *
     * Napomena o `secret word`: to je tajna iz Skrill naloga koja sluzi ISKLJUCIVO za verifikaciju
     * IPN-a. Nikad se ne loguje, ne salje u zahtjevu i ne cuva u bazi — samo config/payments.php ->
     * env() (AGENTS.md pravilo 7).
     */
    private function expectedSignature(string $transactionId, string $mbAmount, string $mbCurrency, string $status): string
    {
        return strtoupper(md5(
            $this->merchantId
            .$transactionId
            .strtoupper(md5($this->secretWord))
            .$mbAmount
            .$mbCurrency
            .$status
        ));
    }
}

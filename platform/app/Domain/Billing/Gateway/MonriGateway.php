<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\Exceptions\GatewayRefundNotSupportedException;
use App\Domain\Billing\Exceptions\InvalidGatewayAmountException;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Monri WebPay v2 "form (redirect)" integracija — PODRAZUMIJEVANI karticni gateway za BiH/region
 * (regionalni konkurent WSPay-u; podrzava BAM i lokalne acquirere, sto je razlog izbora).
 *
 * PCI DSS OBIM — najvaznija cinjenica o ovoj klasi: karticni podaci NIKAD ne prolaze kroz nasu
 * aplikaciju. initiate() samo izracuna polja i digest; pacijentov browser POST-uje formu direktno na
 * Monri hostovanu stranicu (`https://ipg.monri.com/v2/form`), gdje pacijent unosi PAN/CVV. Nas
 * server ne vidi, ne loguje i ne cuva nijedan karticni podatak, pa integracija ostaje u SAQ A
 * obimu. Zabranjeno je dodavati bilo kakvu metodu koja prima karticne podatke (AGENTS.md pravilo 7).
 *
 * DVA RAZLICITA DIGESTA (izvor cestih gresaka, zato eksplicitno):
 *  1. ZAHTJEV (polje `digest` u formi): sha512(merchant_key + order_number + amount + currency),
 *     gdje je `amount` u MINOR UNITIMA (10000 = 100.00). Potvrdjeno u docs.monri.com
 *     "How to calculate digest" / "Form (redirect)".
 *  2. CALLBACK: sha512(merchant_key + SIROVO_TIJELO_ZAHTJEVA), predan u zaglavlju
 *     `authorization: WP3-callback <digest>` (duplirano i u `http_authorization`). Potvrdjeno u
 *     docs.monri.com "Responses and notifications". To NIJE ista formula kao za zahtjev — digest
 *     callbacka pokriva CIJELO tijelo (svih ~28 polja), sto je strogo jace od potpisa nad cetiri
 *     polja, jer stiti i `status`/`response_code`/`approval_code` od izmjene u prenosu.
 *
 * Ova klasa NIKAD ne pravi izlazni HTTP poziv (nema Http facade upotrebe) — form integracija je
 * cisto racunanje polja, pa `Http::preventStrayRequests()` u testovima nema sta da uhvati.
 */
final readonly class MonriGateway implements PaymentGateway
{
    public const string IDENTIFIER = 'monri';

    /**
     * Zvanicna test i produkciona forma. Default u config/payments.php je TEST URL — pogresna
     * konfiguracija tako nikad ne posalje stvarnu transakciju na produkcioni acquirer.
     */
    public const string TEST_FORM_URL = 'https://ipgtest.monri.com/v2/form';

    public const string PRODUCTION_FORM_URL = 'https://ipg.monri.com/v2/form';

    /**
     * Shema u `authorization` zaglavlju callbacka. Poredjenje sheme je case-sensitive.
     *
     * TODO(monri-docs): potvrditi iz zvanicne Monri dokumentacije da li je shema u zaglavlju uvijek
     * tacno "WP3-callback" (ta velicina slova) i da li je odvojena tacno jednim razmakom od digesta,
     * ili klijent mora tolerisati druge oblike (npr. "wp3-callback", visestruki razmaci). Trenutna
     * implementacija trimuje i zahtijeva tacno tu shemu; ako Monri ikad posalje drugaciju velicinu
     * slova, autentican callback bi bio ODBIJEN (fail-closed, sto je ispravan smjer greske, ali bi
     * zaustavilo naplatu — zato je ovo prva stvar koju treba potvrditi pri pustanju u rad).
     */
    private const string CALLBACK_AUTH_SCHEME = 'WP3-callback';

    private const string APPROVED_STATUS = 'approved';

    private const string APPROVED_RESPONSE_CODE = '0000';

    public function __construct(
        private string $authenticityToken,
        private string $merchantKey,
        private string $formUrl,
        private string $successUrl,
        private string $cancelUrl,
        private string $callbackUrl,
        private string $language = 'bs',
        private string $transactionType = 'purchase',
        private string $orderInfoPrefix = 'NađiTermin',
    ) {}

    public function identifier(): string
    {
        return self::IDENTIFIER;
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::Card;
    }

    public function initiate(Invoice $invoice, string $orderNumber, GatewayCustomer $customer): GatewayRedirect
    {
        $amount = self::toMinorUnits($invoice);
        $currency = $invoice->currency;

        $fields = [
            'authenticity_token' => $this->authenticityToken,
            'order_number' => $orderNumber,
            'amount' => $amount,
            'currency' => $currency,
            'transaction_type' => $this->transactionType,
            // `order_info` se prikazuje platiocu na Monri stranici i ide u izvod. Sadrzi ISKLJUCIVO
            // referencu placanja — nikad naziv usluge, dijagnozu ni bilo sta klinicko (Ustav §7).
            'order_info' => $this->orderInfoPrefix.' '.$orderNumber,
            'ch_full_name' => $customer->fullName,
            'language' => $this->language,
            'success_url_override' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
            'callback_url' => $this->callbackUrl,
            'digest' => $this->requestDigest($orderNumber, $amount, $currency),
        ];

        if ($customer->email !== null && $customer->email !== '') {
            $fields['ch_email'] = $customer->email;
        }

        return new GatewayRedirect(
            gateway: self::IDENTIFIER,
            method: GatewayRedirect::METHOD_POST,
            url: $this->formUrl,
            fields: $fields,
            providerReference: $orderNumber,
        );
    }

    public function verifyCallback(GatewayCallback $callback): GatewayCallbackResult
    {
        // KORAK 1 — autenticnost, PRIJE bilo kakvog tumacenja sadrzaja. Nista ispod ove tacke ne
        // smije se izvrsiti nad nepotpisanim tijelom.
        $providedDigest = $this->digestFromAuthorizationHeader($callback);

        if ($providedDigest === null) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        $expectedDigest = hash('sha512', $this->merchantKey.$callback->rawBody);

        // hash_equals, nikad `===`: poredjenje potpisa u konstantnom vremenu. `===` nad stringovima
        // izlazi na prvom razlicitom bajtu, sto napadacu daje mjerljiv kanal za rekonstrukciju
        // ocekivanog digesta bajt po bajt (timing napad).
        if (! hash_equals($expectedDigest, $providedDigest)) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        // KORAK 2 — citanje podataka iz ISTIH BAJTOVA koji su potpisani, ne iz $callback->params.
        // Kad bi se citalo iz params (Laravel request bag), verifikovali bismo jedno tijelo a
        // odlucivali po drugom: ko god moze uticati na parsiranje/normalizaciju parametara mogao bi
        // proturiti drugaciji `status` od onog koji je Monri potpisao.
        /** @var mixed $decoded */
        $decoded = json_decode($callback->rawBody, true);

        if (! is_array($decoded)) {
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        $orderNumber = self::stringField($decoded, 'order_number');
        $amount = self::stringField($decoded, 'amount');
        $currency = self::stringField($decoded, 'currency');

        if ($orderNumber === null || $amount === null || $currency === null) {
            // Potpisano, ali nekompletno tijelo — bez reference nema sta da se poveze sa nasim
            // redom, pa se tretira kao neverifikovano (ne mijenja se nista).
            return GatewayCallbackResult::unverified(self::IDENTIFIER);
        }

        $approved = self::stringField($decoded, 'status') === self::APPROVED_STATUS
            && self::stringField($decoded, 'response_code') === self::APPROVED_RESPONSE_CODE;

        if (! $approved) {
            return GatewayCallbackResult::declined(self::IDENTIFIER, $orderNumber);
        }

        return GatewayCallbackResult::approved(
            gateway: self::IDENTIFIER,
            providerReference: $orderNumber,
            amount: self::fromMinorUnits($amount),
            currency: $currency,
        );
    }

    public function supportsRefund(): bool
    {
        // Monri KAO PROVAJDER podrzava refundaciju (Transaction API), ali NASA integracija je nema —
        // vidi TODO u refund(). False je ovdje istina o nasoj integraciji, ne o Monriju.
        return false;
    }

    public function refund(Payment $payment): GatewayRefund
    {
        /*
         * TODO(monri-docs): implementirati refundaciju preko Monri Transaction API-ja. Tacna pitanja
         * koja treba potvrditi iz zvanicne dokumentacije (docs.monri.com, sekcija Transaction API) i
         * BEZ kojih bi svaka implementacija bila nagadjanje nad stvarnim novcem:
         *   1. Tacan endpoint i HTTP metod za refundaciju (`POST /v2/transaction/refund`?) i da li
         *      se koristi `transaction_id`, `order_number` ili `systan` kao identifikator originalne
         *      transakcije.
         *   2. Autentikacija API poziva: da li je to isti `authenticity_token` + digest kao u form
         *      integraciji, ili zaseban API kljuc/HMAC (i tacan format `Authorization` zaglavlja).
         *   3. Tacna formula digesta za refund zahtjev (koja polja i u kom redu ulaze u sha512) —
         *      NE smije se pretpostaviti da je ista kao formula za formu.
         *   4. Da li je podrzana parcijalna refundacija i u kojim jedinicama se salje iznos
         *      (minor units kao u formi, ili decimalno).
         *
         * Do tada refundacija se radi rucno u Monri merchant panelu, a `payments.status` se onda
         * uskladjuje pozivom PaymentService::refund(). Baca se namjerno: tiho vracanje
         * accepted: false bi omogucilo da red predje u 'refunded' bez ijednog vracenog feninga.
         */
        throw GatewayRefundNotSupportedException::forGateway(self::IDENTIFIER);
    }

    /**
     * sha512(merchant_key + order_number + amount + currency), amount u minor unitima.
     * Primjer iz zvanicne dokumentacije: key "2345klj", order "abcdef", amount "54321",
     * currency "EUR" -> sha512("2345kljabcdef54321EUR").
     */
    private function requestDigest(string $orderNumber, string $amountMinorUnits, string $currency): string
    {
        return hash('sha512', $this->merchantKey.$orderNumber.$amountMinorUnits.$currency);
    }

    private function digestFromAuthorizationHeader(GatewayCallback $callback): ?string
    {
        // `http_authorization` je duplikat koji Monri salje jer neki web serveri (CGI/FastCGI
        // konfiguracije) ne propustaju `Authorization` do aplikacije.
        $header = $callback->header('authorization') ?? $callback->header('http_authorization');

        if ($header === null || $header === '') {
            return null;
        }

        $parts = explode(' ', trim($header), 2);

        if (count($parts) !== 2 || $parts[0] !== self::CALLBACK_AUTH_SCHEME) {
            return null;
        }

        $digest = trim($parts[1]);

        return $digest === '' ? null : $digest;
    }

    /**
     * `invoices.total_amount` je decimal(.., 2) cast (npr. "100.00"); Monri trazi minor unite.
     * bcmul sa scale 0 ovdje ne moze izgubiti ni fening jer ulaz ima tacno dvije decimale.
     *
     * is_numeric() nije ustupak statickoj analizi nego fail-closed provjera nad novcem: cast obecava
     * numericki string, ali ga tip kolone ne garantuje, a bcmath ulaz mora biti numeric-string.
     * Iznos se ovdje NIKAD ne "popravlja" castom u float ni tihom nulom — pogresan iznos bi bio
     * potpisan u digest i naplacen pacijentu kao valjan (vidi InvalidGatewayAmountException).
     */
    private static function toMinorUnits(Invoice $invoice): string
    {
        $amount = $invoice->total_amount;

        if (! is_numeric($amount)) {
            throw InvalidGatewayAmountException::forInvoice(self::IDENTIFIER, $invoice->id);
        }

        return bcmul($amount, '100', 0);
    }

    private static function fromMinorUnits(string $amount): string
    {
        return bcdiv(is_numeric($amount) ? $amount : '0', '100', 2);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private static function stringField(array $body, string $key): ?string
    {
        /** @var mixed $value */
        $value = $body[$key] ?? null;

        // Monri salje `response_code` kao string ("0000"), ali `amount` moze doci kao broj — zato
        // is_scalar, ne is_string. Bool se namjerno ne prihvata (nema takvog potpisanog polja i
        // "1"/"" iz boola bi bilo tiho pogresno tumacenje).
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) || is_float($value) ? (string) $value : null;
    }
}

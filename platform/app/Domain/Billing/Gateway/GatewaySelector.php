<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

use App\Domain\Billing\Exceptions\GatewayNotConfiguredException;
use App\Domain\Billing\Exceptions\UnknownPaymentGatewayException;
use Illuminate\Support\Facades\Config;

/**
 * Bira platnog provajdera PO KONFIGURACIJI, nikad po hardkodovanoj odluci u kodu — isti razlog zbog
 * kojeg FiscalizationAdapter ima bind u AppServiceProvider-u umjesto `new` poziva u InvoiceService.
 *
 * Podrazumijevani lanac (config/payments.php): `default` = monri, `fallback` = skrill. Ako
 * podrazumijevani provajder nije upotrebljiv (ugasen ili bez kredencijala), selektor prelazi na
 * rezervni; ako ni on nije upotrebljiv, vraca NullPaymentGateway. Ta zadnja stepenica je namjerno
 * FAIL-SAFE, ne fail-loud: okruzenje bez kredencijala ne smije praviti nikakav vanjski poziv, a
 * pucanje aplikacije zbog nepostavljenog platnog provajdera bi zaustavilo i dijelove sistema koji sa
 * placanjem nemaju nista (npr. hitno rutiranje — AGENTS.md pravilo 8).
 *
 * Za razliku od default(), resolve() BACA kad je provajder eksplicitno zatrazen po imenu a nije
 * konfigurisan: tu je pozivalac (callback ruta, admin akcija) rekao TACNO koga zeli, pa tiho
 * podmetanje drugog provajdera bilo bi gore od greske.
 *
 * Konfiguracija se cita kroz konstruktor sa opcionim argumentom, umjesto kroz Config facade u svakoj
 * metodi: testovi tako mogu predati konfiguraciju direktno, a container i dalje moze autowire-ovati
 * klasu bez ijednog binda (Laravel koristi default vrijednost za neresolvabilan primitiv).
 */
final class GatewaySelector
{
    /**
     * Imena koja ovaj selektor zna napraviti. Sve ostalo je UnknownPaymentGatewayException.
     *
     * @var list<string>
     */
    private const array SUPPORTED = [
        MonriGateway::IDENTIFIER,
        SkrillGateway::IDENTIFIER,
        NullPaymentGateway::IDENTIFIER,
    ];

    /**
     * Kredencijali bez kojih provajder NE MOZE ispravno raditi. `urls.callback_base` je ukljucen
     * namjerno: bez callback URL-a placanje bi se pokrenulo ali se nikad ne bi moglo potvrditi, sto
     * je gore od "provajder nije dostupan" (pacijent bi platio, a faktura ostala neplacena).
     *
     * @var array<string, list<string>>
     */
    private const array REQUIRED_KEYS = [
        MonriGateway::IDENTIFIER => ['authenticity_token', 'merchant_key'],
        SkrillGateway::IDENTIFIER => ['pay_to_email', 'merchant_id', 'secret_word'],
        NullPaymentGateway::IDENTIFIER => [],
    ];

    /** @var array<array-key, mixed> */
    private readonly array $config;

    /**
     * @param  array<array-key, mixed>|null  $config  Sadrzaj config/payments.php; null cita iz Config repozitorija.
     */
    public function __construct(?array $config = null)
    {
        $this->config = $config ?? self::configFromRepository();
    }

    /**
     * Provajder za novo placanje: default -> fallback -> Null.
     */
    public function default(): PaymentGateway
    {
        $default = self::stringValue($this->config, 'default', NullPaymentGateway::IDENTIFIER);

        if ($this->isUsable($default)) {
            return $this->make($default);
        }

        $fallback = self::stringValue($this->config, 'fallback', '');

        if ($fallback !== '' && $fallback !== $default && $this->isUsable($fallback)) {
            return $this->make($fallback);
        }

        return new NullPaymentGateway;
    }

    /**
     * Provajder po imenu — koristi callback ruta (/webhooks/payments/{gateway}), gdje se potpis MORA
     * verifikovati tacno onim provajderom kojem je callback adresiran.
     *
     * @throws UnknownPaymentGatewayException
     * @throws GatewayNotConfiguredException
     */
    public function resolve(string $identifier): PaymentGateway
    {
        if (! in_array($identifier, self::SUPPORTED, true)) {
            throw UnknownPaymentGatewayException::forIdentifier($identifier, self::SUPPORTED);
        }

        if (! $this->isUsable($identifier)) {
            throw GatewayNotConfiguredException::forGateway($identifier, $this->missingKeys($identifier));
        }

        return $this->make($identifier);
    }

    /**
     * Da li je provajder ukljucen I ima sve kredencijale. Oba uslova moraju vaziti — `enabled: true`
     * bez kljuca je konfiguraciona greska koja se ovdje hvata, ne u trenutku placanja.
     */
    public function isUsable(string $identifier): bool
    {
        if (! in_array($identifier, self::SUPPORTED, true)) {
            return false;
        }

        if ($identifier === NullPaymentGateway::IDENTIFIER) {
            // Null gateway je uvijek "upotrebljiv" jer nema sta da mu fali, ali se nikad ne bira
            // preko default()/fallback lanca osim kao zadnja stepenica.
            return true;
        }

        $gatewayConfig = $this->gatewayConfig($identifier);

        if (self::boolValue($gatewayConfig, 'enabled') !== true) {
            return false;
        }

        return $this->missingKeys($identifier) === [];
    }

    /**
     * @return list<string>
     */
    private function missingKeys(string $identifier): array
    {
        $gatewayConfig = $this->gatewayConfig($identifier);
        $missing = [];

        foreach (self::REQUIRED_KEYS[$identifier] ?? [] as $key) {
            if (self::stringValue($gatewayConfig, $key, '') === '') {
                $missing[] = 'gateways.'.$identifier.'.'.$key;
            }
        }

        if ($identifier !== NullPaymentGateway::IDENTIFIER && $this->callbackBase() === '') {
            $missing[] = 'urls.callback_base';
        }

        return $missing;
    }

    private function make(string $identifier): PaymentGateway
    {
        $gatewayConfig = $this->gatewayConfig($identifier);

        return match ($identifier) {
            MonriGateway::IDENTIFIER => new MonriGateway(
                authenticityToken: self::stringValue($gatewayConfig, 'authenticity_token', ''),
                merchantKey: self::stringValue($gatewayConfig, 'merchant_key', ''),
                formUrl: self::stringValue($gatewayConfig, 'form_url', MonriGateway::TEST_FORM_URL),
                successUrl: $this->url('success'),
                cancelUrl: $this->url('cancel'),
                callbackUrl: $this->callbackUrlFor($identifier),
                language: self::stringValue($gatewayConfig, 'language', 'bs'),
                transactionType: self::stringValue($gatewayConfig, 'transaction_type', 'purchase'),
                orderInfoPrefix: self::stringValue($this->config, 'brand_name', 'NađiTermin'),
            ),
            SkrillGateway::IDENTIFIER => new SkrillGateway(
                payToEmail: self::stringValue($gatewayConfig, 'pay_to_email', ''),
                merchantId: self::stringValue($gatewayConfig, 'merchant_id', ''),
                secretWord: self::stringValue($gatewayConfig, 'secret_word', ''),
                checkoutUrl: self::stringValue($gatewayConfig, 'checkout_url', SkrillGateway::CHECKOUT_URL),
                successUrl: $this->url('success'),
                cancelUrl: $this->url('cancel'),
                callbackUrl: $this->callbackUrlFor($identifier),
                language: self::stringValue($gatewayConfig, 'language', 'EN'),
                recipientDescription: self::stringValue($this->config, 'brand_name', 'NađiTermin'),
            ),
            default => new NullPaymentGateway,
        };
    }

    /**
     * Callback URL nosi ime provajdera kao zadnji segment, isto kao ruta koja ga prima — tako
     * kontroler zna kojim potpisom da verifikuje zahtjev, bez nagadjanja po obliku tijela.
     */
    private function callbackUrlFor(string $identifier): string
    {
        $base = $this->callbackBase();

        return $base === '' ? '' : rtrim($base, '/').'/'.$identifier;
    }

    private function callbackBase(): string
    {
        return $this->url('callback_base');
    }

    private function url(string $key): string
    {
        $urls = $this->config['urls'] ?? null;

        return is_array($urls) ? self::stringValue($urls, $key, '') : '';
    }

    /**
     * @return array<array-key, mixed>
     */
    private function gatewayConfig(string $identifier): array
    {
        $gateways = $this->config['gateways'] ?? null;

        if (! is_array($gateways)) {
            return [];
        }

        $gateway = $gateways[$identifier] ?? null;

        return is_array($gateway) ? $gateway : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function configFromRepository(): array
    {
        /** @var mixed $config */
        $config = Config::get('payments', []);

        return is_array($config) ? $config : [];
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function stringValue(array $config, string $key, string $default): string
    {
        /** @var mixed $value */
        $value = $config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function boolValue(array $config, string $key): bool
    {
        /** @var mixed $value */
        $value = $config[$key] ?? null;

        return $value === true;
    }
}

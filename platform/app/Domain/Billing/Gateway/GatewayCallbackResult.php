<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Rezultat verifikacije callbacka: dokaz autenticnosti (kroz `outcome`, vidi GatewayCallbackOutcome),
 * nasa referenca placanja i — kad je callback autentican i odobren — POTPISANI iznos i valuta.
 *
 * `amount`/`currency` su namjerno normalizovani na decimalni string sa dvije decimale, bez obzira
 * na to sto Monri javlja iznos u minor unitima (10000 = 100.00) a Skrill decimalno: mjesanje dvije
 * jedinice u istom polju je greska koja se otkrije samo u produkciji, na stvarnom novcu.
 *
 * Ovdje se NE cuva ni sirovo tijelo, ni potpis, ni bilo koji karticni podatak — objekat prezivi
 * verifikaciju samo sa onim sto je potrebno za odluku o stanju placanja (AGENTS.md pravilo 7).
 */
final readonly class GatewayCallbackResult
{
    private function __construct(
        public string $gateway,
        public GatewayCallbackOutcome $outcome,
        public ?string $providerReference,
        public ?string $amount = null,
        public ?string $currency = null,
    ) {}

    public static function unverified(string $gateway): self
    {
        // Bez reference: neverifikovan callback ne smije ni identifikovati red placanja, da se ne
        // moze upotrijebiti kao orakul postojanja fakture (vidi PaymentCallbackController).
        return new self($gateway, GatewayCallbackOutcome::Unverified, null);
    }

    public static function approved(string $gateway, string $providerReference, string $amount, string $currency): self
    {
        return new self($gateway, GatewayCallbackOutcome::Approved, $providerReference, $amount, $currency);
    }

    public static function declined(string $gateway, string $providerReference): self
    {
        return new self($gateway, GatewayCallbackOutcome::Declined, $providerReference);
    }

    public static function pending(string $gateway, string $providerReference): self
    {
        return new self($gateway, GatewayCallbackOutcome::Pending, $providerReference);
    }

    public function isAuthentic(): bool
    {
        return $this->outcome !== GatewayCallbackOutcome::Unverified;
    }
}

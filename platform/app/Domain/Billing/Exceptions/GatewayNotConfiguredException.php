<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

/**
 * Baceno kad je provajder EKSPLICITNO zatrazen po imenu (GatewaySelector::resolve()) ali mu u
 * config/payments.php fale kredencijali ili je ugasen. Poruka NIKAD ne sadrzi vrijednost tajne —
 * samo imena kljuceva koji fale (AGENTS.md pravilo 7).
 *
 * Napomena: GatewaySelector::default() ovo NE baca — tamo nedostatak konfiguracije vodi na
 * NullPaymentGateway (fail-safe: bez konfiguracije nema nikakvog vanjskog poziva).
 */
final class GatewayNotConfiguredException extends RuntimeException
{
    /**
     * @param  list<string>  $missingKeys
     */
    public static function forGateway(string $gateway, array $missingKeys): self
    {
        return new self(sprintf(
            "Payment gateway '%s' nije konfigurisan. Nedostaju config/payments.php kljucevi: %s.",
            $gateway,
            $missingKeys === [] ? 'gateways.'.$gateway.'.enabled' : implode(', ', $missingKeys),
        ));
    }
}

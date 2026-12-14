<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

/**
 * Rezim fiskalizacije za jednu organizaciju.
 *
 *  - Off      : program ne salje nista; organizacija izdaje racun na vlastitom uredjaju
 *               (postojeci "external_device" rezim, App\Domain\Billing\Fiscalization\FiscalMode).
 *  - Optional : racun se salje kroz red; nedostupan uredjaj NE zadrzava naplatu (racun je placen,
 *               fiskalizacija se ponavlja u pozadini).
 *  - Required : fail-closed; dok racun nije fiskalizovan on se ne smatra izdatim/placenim
 *               ("ceka fiskalizaciju").
 */
enum FiscalOperatingMode: string
{
    case Off = 'off';
    case Optional = 'optional';
    case Required = 'required';

    public function isActive(): bool
    {
        return $this !== self::Off;
    }
}

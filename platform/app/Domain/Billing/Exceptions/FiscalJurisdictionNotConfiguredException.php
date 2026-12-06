<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\FiscalJurisdiction;
use RuntimeException;

/**
 * Baceno kad je jurisdikcija PREPOZNATA (adapter postoji) ali nije upotrebljivo konfigurisana:
 * `enabled` je false, ili endpoint/kredencijal fiskalnog uredjaja/servisa nije postavljen.
 *
 * I ovdje je fail-closed namjeran. Alternativa — vratiti lokalnu sintetsku referencu kad
 * konfiguracija fali — proizvela bi fakturu koja u bazi IZGLEDA fiskalizovano
 * (`fiscalized_at` postavljen) a nijedan promet nije prijavljen poreskoj upravi. To je gori ishod
 * od pada naplate, jer se otkriva tek u poreskoj kontroli.
 */
final class FiscalJurisdictionNotConfiguredException extends RuntimeException
{
    public static function disabled(FiscalJurisdiction $jurisdiction): self
    {
        return new self(sprintf(
            "Fiskalizacija za jurisdikciju '%s' (%s) nije ukljucena ".
            '(config/fiscalization.php jurisdictions.%s.enabled = false). Fiskalizacija je '.
            'fail-closed: ne postoji tihi no-op fallback, jer bi faktura ostala placena a '.
            'neprijavljena.',
            $jurisdiction->value,
            $jurisdiction->taxAuthorityLabel(),
            $jurisdiction->value,
        ));
    }

    public static function missingSetting(FiscalJurisdiction $jurisdiction, string $setting): self
    {
        return new self(sprintf(
            "Fiskalizacija za jurisdikciju '%s' (%s) nema postavljen obavezan parametar '%s' ".
            '(config/fiscalization.php jurisdictions.%s.%s). Vidi .env.example za naziv env '.
            'promjenljive; tajne idu kroz secrets manager, nikad u repo.',
            $jurisdiction->value,
            $jurisdiction->taxAuthorityLabel(),
            $setting,
            $jurisdiction->value,
            $setting,
        ));
    }
}

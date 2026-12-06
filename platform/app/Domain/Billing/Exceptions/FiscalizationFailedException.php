<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Enums\FiscalJurisdiction;
use RuntimeException;

/**
 * Baceno kad fiskalni uredjaj/servis odbije zahtjev, ne odgovori, ili odgovori bez fiskalnog broja
 * racuna.
 *
 * AGENTS.md pravilo 7: poruka izuzetka nosi SAMO jurisdikciju, ID fakture i HTTP status/naziv
 * polja koje fali — nikad tijelo zahtjeva, tijelo odgovora, iznos, kredencijal ni bilo sta iz
 * fakture. Izuzetak zavrsava u aplikacionom logu, a aplikacioni log nije audit log.
 */
final class FiscalizationFailedException extends RuntimeException
{
    public static function providerRejected(FiscalJurisdiction $jurisdiction, string $invoiceId, int $status): self
    {
        return new self(sprintf(
            "Fiskalni servis za jurisdikciju '%s' je odbio zahtjev za fakturu %s (HTTP %d). ".
            'Faktura ostaje NEFISKALIZOVANA i nijedna fiskalna kolona nije upisana — ponovi nakon '.
            'sto se uzrok rijesi.',
            $jurisdiction->value,
            $invoiceId,
            $status,
        ));
    }

    public static function unreachable(FiscalJurisdiction $jurisdiction, string $invoiceId): self
    {
        return new self(sprintf(
            "Fiskalni servis za jurisdikciju '%s' nije dostupan za fakturu %s (mrezna greska ili ".
            'timeout). Faktura ostaje NEFISKALIZOVANA.',
            $jurisdiction->value,
            $invoiceId,
        ));
    }

    public static function missingResponseField(FiscalJurisdiction $jurisdiction, string $invoiceId, string $field): self
    {
        return new self(sprintf(
            "Odgovor fiskalnog servisa za jurisdikciju '%s' (faktura %s) nema obavezno polje '%s'. ".
            'Ovo je najcesce znak da se stvarni format odgovora razlikuje od onog koji adapter '.
            'ocekuje — tacan format MORA biti potvrdjen iz zvanicne dokumentacije te poreske uprave '.
            '(vidi docblock adaptera), a ne pogadjan.',
            $jurisdiction->value,
            $invoiceId,
            $field,
        ));
    }
}

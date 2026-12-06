<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Domain\Billing\FiscalPayload;
use LogicException;

/**
 * Baceno kad adapter pokusa da u fiskalni payload upise kljuc koji nije na
 * FiscalPayload::ALLOWED_KEYS listi, ili vrijednost koja nije skalar.
 *
 * Ustav §7: ovo je programerska greska u adapteru, ne stanje sistema — zato LogicException, i
 * zato fail-closed umjesto tihog ciscenja. Tiho ispustanje nepoznatog kljuca bi sakrilo od
 * revizije da je neko poceo slati klinicki podatak fiskalnom provajderu.
 */
final class FiscalPayloadNotAllowedException extends LogicException
{
    public static function forKey(string $key): self
    {
        return new self(sprintf(
            "Kljuc '%s' nije dozvoljen u fiskalnom payloadu (Ustav §7 — fiskalni racun ne smije ".
            'nositi klinicki podatak). Dozvoljeni kljucevi: %s. Ako je novo polje stvarno potrebno, '.
            'dodaj ga svjesno u FiscalPayload::ALLOWED_KEYS uz obrazlozenje da ne nosi klinicki sadrzaj.',
            $key,
            implode(', ', FiscalPayload::ALLOWED_KEYS),
        ));
    }

    public static function forNonScalarValue(string $key): self
    {
        return new self(sprintf(
            "Vrijednost kljuca '%s' u fiskalnom payloadu nije skalar. Ugnijezdene strukture su ".
            'zabranjene jer se u njima najlakse nesvjesno prenese cijeli objekat fakture ili stavke '.
            '(Ustav §7) — mapiraj polje-po-polje u skalarne vrijednosti.',
            $key,
        ));
    }
}

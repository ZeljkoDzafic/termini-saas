<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use RuntimeException;

/**
 * Klijentu je online zakazivanje kod ovog biznisa blokirano (rucno ili zbog nedolazaka). Termin
 * se i dalje moze dogovoriti telefonom/na recepciji (pravilo 8: kontakt biznisa je uvijek dostupan).
 */
final class OnlineBookingBlockedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Online zakazivanje je blokirano za ovog klijenta.');
    }
}

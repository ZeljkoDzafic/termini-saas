<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

enum FiscalOutcomeStatus: string
{
    /** Racun je fiskalizovan (ukljucujuci slucaj "stampac pao poslije fiskalizacije"). */
    case Fiscalized = 'fiscalized';

    /** Sigurno NIJE fiskalizovan i ponavljanje istog zahtjeva nema smisla (greska sadrzaja/kljuca). */
    case Rejected = 'rejected';

    /** Nepoznat ishod: zahtjev je mozda stigao do uredjaja. Prije ponovnog slanja obavezna provjera. */
    case Unknown = 'unknown';

    /** Prolazna greska prije fiskalizacije; ponoviti uz backoff. */
    case Retry = 'retry';
}

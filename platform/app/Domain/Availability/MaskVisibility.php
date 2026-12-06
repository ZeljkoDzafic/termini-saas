<?php

declare(strict_types=1);

namespace App\Domain\Availability;

/**
 * Rezultat odluke CrossPracticeBusyMask::visibilityFor() — koliko detalja o jednom
 * provider_absences redu smije vidjeti posmatrac iz date organizacije.
 */
enum MaskVisibility
{
    /** Posmatrac ne vidi nista — ni interval ni cinjenicu da odsustvo postoji. */
    case Hidden;

    /** Posmatrac vidi samo da je interval zauzet, bez razloga, naziva ordinacije ili pacijenta. */
    case MaskOnly;

    /** Posmatrac vidi i razlog (absence_type/note) — samo unutar iste ordinacije koja ga je upisala. */
    case Details;
}

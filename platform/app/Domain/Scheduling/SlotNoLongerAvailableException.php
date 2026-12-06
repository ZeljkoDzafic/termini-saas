<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;
use Throwable;

/**
 * Ustav §5 / T303: bacen kad BookingService::confirm() otkrije da obavezan resurs (pruzalac,
 * stolica, oprema) vise nije dostupan — bilo kroz ponovnu provjeru unutar transakcije (korak 7
 * booking algoritma), bilo kroz PostgreSQL `EXCLUDE USING gist` (SQLSTATE 23P01), koji je
 * "posljednja zastita od kolizije" (ARCHITECTURE.md "Zakazivanje") kad dva konkurentna zahtjeva
 * prodju aplikacionu provjeru istovremeno.
 */
final class SlotNoLongerAvailableException extends RuntimeException
{
    public function __construct(string $message = 'Termin vise nije dostupan — neko drugi je u medjuvremenu rezervisao potreban resurs.', ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}

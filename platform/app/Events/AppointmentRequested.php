<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan kad INDIRECT booking zahtjev kreira `requested` termin
 * (ADR-0005) — prije nego osoblje potvrdi tacnu uslugu/pruzaoca/trajanje.
 */
final class AppointmentRequested
{
    use Dispatchable;

    public function __construct(public readonly string $appointmentId) {}
}

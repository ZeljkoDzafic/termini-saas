<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan kad BookingService::confirm() uspjesno rezervise sve
 * obavezne resurse i termin postane 'confirmed' (Ustav §5).
 */
final class AppointmentConfirmed
{
    use Dispatchable;

    /**
     * @param  string|null  $organizationId  potrebno slusaocima van zahtjeva (queue): bez njega
     *                                       RLS ne dozvoljava citanje termina.
     * @param  bool  $quiet  bez poruke klijentu (npr. nastavak serije: klijent dobija jednu poruku za prvi termin)
     */
    public function __construct(public readonly string $appointmentId, public readonly ?string $organizationId = null, public readonly bool $quiet = false) {}
}

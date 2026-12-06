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
     */
    public function __construct(public readonly string $appointmentId, public readonly ?string $organizationId = null) {}
}

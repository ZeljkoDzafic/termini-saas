<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan iz Scheduling\NoShowService kad pacijent ne dodje na
 * potvrdjen termin.
 */
final class AppointmentNoShow
{
    use Dispatchable;

    public function __construct(public readonly string $appointmentId) {}
}

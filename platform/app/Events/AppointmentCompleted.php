<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Emitovan iz Scheduling\AppointmentLifecycleService kad termin predje u `completed`. Slusaju ga
 * CRM (brojac posjeta, bodovi lojalnosti) i ostali moduli koji reaguju na zavrsenu posjetu.
 */
final class AppointmentCompleted
{
    use Dispatchable;

    public function __construct(public readonly string $appointmentId) {}
}

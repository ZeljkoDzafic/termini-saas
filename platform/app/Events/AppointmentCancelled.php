<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan pri otkazivanju termina (pacijent/osoblje, ili CancelWithNotice
 * rezolucija iz RescheduleWorkflow-a).
 */
final class AppointmentCancelled
{
    use Dispatchable;

    public function __construct(
        public readonly string $appointmentId,
        public readonly string $reason = 'unspecified',
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use RuntimeException;

/**
 * Prelaz statusa termina koji tok prijema ne dozvoljava (npr. "zavrsen" termin ponovo "u toku").
 * Filament akcije ga hvataju i prikazuju kao notifikaciju, nikad kao 500.
 */
final class InvalidAppointmentTransitionException extends RuntimeException
{
    public static function between(string $appointmentId, AppointmentStatus $from, AppointmentStatus $to): self
    {
        return new self(sprintf(
            'Termin %s ne moze preci iz statusa "%s" u "%s".',
            $appointmentId,
            $from->value,
            $to->value,
        ));
    }
}

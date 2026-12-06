<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use DomainException;

final class AppointmentCannotBeRescheduledException extends DomainException
{
    public static function status(AppointmentStatus $status): self
    {
        return new self(sprintf('Premjestiti se moze samo potvrdjen termin (status: %s).', $status->value));
    }

    public static function pastTime(): self
    {
        return new self('Termin se ne moze premjestiti u proslost.');
    }
}

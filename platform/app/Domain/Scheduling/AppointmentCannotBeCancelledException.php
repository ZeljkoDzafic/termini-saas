<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use DomainException;

final class AppointmentCannotBeCancelledException extends DomainException
{
    public static function notFound(): self
    {
        return new self('Termin ne postoji ili ne pripada pacijentu.');
    }

    public static function pastDeadline(): self
    {
        return new self('Rok za online otkaz je prosao.');
    }
}
